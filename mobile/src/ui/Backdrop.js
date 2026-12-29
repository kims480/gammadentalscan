import React from 'react';
import { View, StyleSheet } from 'react-native';
import { LinearGradient } from 'expo-linear-gradient';
import { colors, isGlass } from '../theme';

// Liquid glass needs soft colour behind it. The top and bottom edges of the page are plain left-to-right blends, so the
// top bar and the tab bar (which sit outside the page) can continue them without a seam: see EdgeTop and EdgeBottom.
const ACROSS = { start: { x: 0, y: 0 }, end: { x: 1, y: 0 } };
const Blend = ({ edge, style, children }) => <LinearGradient colors={colors[edge]} {...ACROSS} style={style}>{children}</LinearGradient>;

export const EdgeTop = ({ children, style }) => <Blend edge="glassTop" style={style}>{children}</Blend>;
export const EdgeBottom = ({ children, style }) => <Blend edge="glassBottom" style={style}>{children}</Blend>;

/** A full screen: plain in the light and dark themes, soft colour in the glass theme. */
export function Page({ children }) {
  if (!isGlass()) return children;
  const clear = colors.background + '00';
  return (
    <View style={{ flex: 1, backgroundColor: colors.background }}>
      <View pointerEvents="none" style={StyleSheet.absoluteFill}>
        <View style={{ height: '46%' }}>
          <EdgeTop style={StyleSheet.absoluteFill} />
          <LinearGradient colors={[clear, colors.background]} style={StyleSheet.absoluteFill} />
        </View>
        <View style={{ flex: 1 }} />
        <View style={{ height: '46%' }}>
          <EdgeBottom style={StyleSheet.absoluteFill} />
          <LinearGradient colors={[colors.background, clear]} style={StyleSheet.absoluteFill} />
        </View>
      </View>
      {children}
    </View>
  );
}

export const withPage = (Comp) => function PageOf(props) { return <Page><Comp {...props} /></Page>; };
