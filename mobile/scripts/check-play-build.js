// Checks a built APK against Google Play's technical rules:
//   node scripts/check-play-build.js path/to/app-release.apk      (AAPT=/path/to/aapt)
// - targets Android 16 (API 36) or higher
// - every 64-bit native library supports 16 KB memory pages
// - none of the permissions the app does not need came back through a dependency
const { execFileSync } = require('child_process');

const apk = process.argv[2];
if (!apk) { console.error('Usage: node scripts/check-play-build.js <apk>'); process.exit(1); }
const MIN_TARGET = 36;
const PAGE = 16384;
const opts = { maxBuffer: 256 * 1024 * 1024 };
const problems = [];

const badging = execFileSync(process.env.AAPT || 'aapt', ['dump', 'badging', apk], opts).toString();
const target = Number((badging.match(/targetSdkVersion:'(\d+)'/) || [])[1] || 0);
if (target < MIN_TARGET) problems.push(`targets API ${target}, needs ${MIN_TARGET}`);

const permissions = [...badging.matchAll(/uses-permission(?:-sdk-\d+)?: name='([^']+)'/g)].map((m) => m[1]);
const blocked = (require('../app.json').expo.android.blockedPermissions || []);
permissions.filter((p) => blocked.includes(p)).forEach((p) => problems.push(`requests ${p}`));

// smallest alignment of the loadable (PT_LOAD) segments of a 64-bit little-endian ELF file
function loadAlign(b) {
  if (b.readUInt32BE(0) !== 0x7f454c46 || b[4] !== 2) throw new Error('not a 64-bit ELF file');
  const off = Number(b.readBigUInt64LE(32)), size = b.readUInt16LE(54), count = b.readUInt16LE(56);
  let min = Infinity;
  for (let i = 0; i < count; i++) {
    const p = off + i * size;
    if (b.readUInt32LE(p) === 1) min = Math.min(min, Number(b.readBigUInt64LE(p + 48)));
  }
  return min;
}
const libs = execFileSync('unzip', ['-Z1', apk], opts).toString().split('\n').filter((f) => /^lib\/(arm64-v8a|x86_64)\/.*\.so$/.test(f));
if (!libs.length) problems.push('has no 64-bit native libraries');
for (const lib of libs) {
  const align = loadAlign(execFileSync('unzip', ['-p', apk, lib], opts));
  if (align < PAGE) problems.push(`${lib} is aligned to ${align}, needs ${PAGE}`);
}

console.log(`target API ${target}; ${libs.length} 64-bit libraries checked; permissions:\n  ${permissions.join('\n  ')}`);
if (problems.length) {
  console.error(`\nNot ready for Google Play (${problems.length}):\n- ${problems.join('\n- ')}`);
  process.exit(1);
}
console.log('\nPasses the Google Play technical checks.');
