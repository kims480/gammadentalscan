import React from 'react';
import { View } from 'react-native';
import { Chip } from './index';
import { useI18n } from '../i18n';
import { useThemeMode } from '../themeContext';
import { MODES } from '../theme';

export function ThemeChips() {
  const { t } = useI18n();
  const { mode, setMode } = useThemeMode();
  return (
    <View style={{ flexDirection: 'row', flexWrap: 'wrap', rowGap: 8 }}>
      {MODES.map((m) => <Chip key={m} label={t('theme.' + m)} active={mode === m} onPress={() => setMode(m)} />)}
    </View>
  );
}
