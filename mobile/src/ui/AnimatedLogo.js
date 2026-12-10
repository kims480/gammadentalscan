import React, { useEffect, useState } from 'react';
import Svg, { Path, Polygon, G } from 'react-native-svg';
import { isDark } from '../theme';
import { VIEWBOX, TOOTH, RAYS, WORD, WORD_POLY } from './logoShapes';

const N = RAYS.length;

/**
 * The Gamma logo, drawn from the same artwork as the web site, with the 16 rays running a slow light wave
 * around the tooth and the tooth breathing. It keeps animating for as long as it is on screen.
 * `tone`: 'light' = white wordmark (for dark / green backgrounds), 'dark' = dark teal wordmark.
 */
export default function AnimatedLogo({ width = 200, tone = 'light', symbolOnly = false, still = false, style }) {
  const [phase, setPhase] = useState(0);
  useEffect(() => {
    if (still) return undefined;
    let raf; let last = 0; let alive = true;
    const t0 = Date.now();
    const tick = () => {
      if (!alive) return;
      const now = Date.now();
      if (now - last > 45) { last = now; setPhase(((now - t0) % 3600) / 3600); }
      raf = requestAnimationFrame(tick);
    };
    raf = requestAnimationFrame(tick);
    return () => { alive = false; cancelAnimationFrame(raf); };
  }, [still]);

  const GREEN = isDark() ? '#ff4d5a' : '#28b573';
  const word = tone === 'dark' ? '#013333' : '#ffffff';
  const breathe = 0.82 + 0.18 * (0.5 + 0.5 * Math.cos(2 * Math.PI * (phase * 2)));
  const vb = symbolOnly ? '0 0 61.4 61.4' : VIEWBOX;
  const h = symbolOnly ? width : (width * 66.29) / 186;
  return (
    <Svg width={width} height={h} viewBox={vb} style={style} accessibilityLabel="Gamma Dental Scan">
      <Path d={TOOTH} fill={GREEN} opacity={breathe} />
      {RAYS.map((r, i) => {
        const wave = 0.5 + 0.5 * Math.cos(2 * Math.PI * (i / N - phase));
        const o = still ? 0.9 : 0.25 + 0.75 * wave * wave;
        return (
          <G key={i} opacity={o}>
            <Polygon points={r.p} fill={GREEN} opacity={0.75} />
            <Path d={r.d} fill={GREEN} />
          </G>
        );
      })}
      {symbolOnly ? null : WORD.map((d, i) => <Path key={'w' + i} d={d} fill={word} />)}
      {symbolOnly ? null : WORD_POLY.map((p, i) => <Polygon key={'p' + i} points={p} fill={word} />)}
    </Svg>
  );
}
