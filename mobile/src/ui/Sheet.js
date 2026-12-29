import React from 'react';
import { View, Text, Modal, ScrollView, KeyboardAvoidingView, Platform } from 'react-native';
import { useI18n } from '../i18n';
import { C, Button, Row } from './index';

/** Bottom sheet used by the dialogs (transfer, complete scan, new doctor, ...). */
export function Sheet({ visible, onClose, title, children }) {
  const { t } = useI18n();
  return (
    <Modal visible={visible} animationType="slide" onRequestClose={onClose} transparent>
      <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : undefined} style={{ flex: 1 }}>
        <View style={{ flex: 1, backgroundColor: 'rgba(0,0,0,0.4)', justifyContent: 'flex-end' }}>
          <View style={{ backgroundColor: C.sheet, borderTopLeftRadius: 24, borderTopRightRadius: 24, maxHeight: '92%', padding: 16 }}>
            <Row style={{ justifyContent: 'space-between', marginBottom: 8 }}>
              <Text style={{ fontSize: 18, fontWeight: '800', color: C.dark, flex: 1 }}>{title}</Text>
              <Button kind="ghost" title={t('close')} onPress={onClose} />
            </Row>
            <ScrollView keyboardShouldPersistTaps="handled">{children}</ScrollView>
          </View>
        </View>
      </KeyboardAvoidingView>
    </Modal>
  );
}
