// Adds a release signing config to the generated android/ project (after `expo prebuild`).
// Reads GDS_STORE_FILE / GDS_STORE_PASSWORD / GDS_KEY_ALIAS / GDS_KEY_PASSWORD from the environment.
const fs = require('fs');
const path = require('path');
const dir = path.join(__dirname, '..', 'android');
const need = ['GDS_STORE_FILE', 'GDS_STORE_PASSWORD', 'GDS_KEY_ALIAS', 'GDS_KEY_PASSWORD'];
const missing = need.filter((k) => !process.env[k]);
if (missing.length) { console.error('Missing env: ' + missing.join(', ')); process.exit(1); }

const props = path.join(dir, 'gradle.properties');
let p = fs.readFileSync(props, 'utf8');
if (!p.includes('GDS_STORE_FILE')) {
  p += '\n' + need.map((k) => `${k}=${process.env[k].split('\\').join('/')}`).join('\n') + '\norg.gradle.jvmargs=-Xmx3g -XX:MaxMetaspaceSize=1g\n';
  fs.writeFileSync(props, p);
}
const gradle = path.join(dir, 'app', 'build.gradle');
let g = fs.readFileSync(gradle, 'utf8');
if (!g.includes('signingConfigs.release')) {
  g = g.replace('    buildTypes {', '    signingConfigs {\n        release {\n            storeFile file(GDS_STORE_FILE)\n            storePassword GDS_STORE_PASSWORD\n            keyAlias GDS_KEY_ALIAS\n            keyPassword GDS_KEY_PASSWORD\n        }\n    }\n    buildTypes {');
  const i = g.indexOf('release {', g.indexOf('buildTypes {'));
  g = g.slice(0, i) + g.slice(i).replace(/signingConfig signingConfigs\.debug/, 'signingConfig signingConfigs.release');
  fs.writeFileSync(gradle, g);
}
console.log('release signing configured');
