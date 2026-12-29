// The doctor's notes, always shown at the top of a request (same as the website's request page).
import React, { useState } from 'react';
import { View, Text } from 'react-native';
import { Card, H, P, Row, Button, Field, C } from '../ui';
import { Ionicons } from '../ui/icons';
import { useI18n } from '../i18n';
import { RequestExtras } from '../api/client';
import { friendlyError } from '../api/friendlyError';
import { visibleNotes } from '../requestNotes';

/**
 * extras: the case details once they are loaded (the notes there are the newest); request: what the request itself carried.
 * onSaved() reloads the case details, so both places always agree.
 */
export default function NotesCard({ request, extras, canAdd, onSaved }) {
  const { t } = useI18n();
  const [open, setOpen] = useState(false);
  const [text, setText] = useState('');
  const [busy, setBusy] = useState(false);
  const [err, setErr] = useState('');
  const notes = visibleNotes(request, extras);
  const allowed = extras && extras.can ? !!extras.can.note : canAdd;
  const close = () => { setOpen(false); setText(''); setErr(''); };
  const save = async () => {
    setBusy(true); setErr('');
    try { await RequestExtras.addNote(request.id, { body: text.trim(), is_internal: 0 }); close(); await onSaved(); } catch (e) { setErr(friendlyError(e)); } finally { setBusy(false); }
  };
  return (
    <Card style={{ borderStartWidth: 5, borderStartColor: '#f9a825' }}>
      <Row style={{ justifyContent: 'space-between' }}>
        <Row style={{ flex: 1 }}>
          <Ionicons name="note-text-outline" size={20} color={C.warn} />
          <H style={{ marginStart: 8, flex: 1 }}>{t('doctorNotes')}</H>
        </Row>
        {allowed && !open ? <Button kind="ghost" icon="add" title={t('req.addNoteBtn')} onPress={() => setOpen(true)} /> : null}
      </Row>
      {notes.length === 0 && !open ? <P muted style={{ marginTop: 6 }}>{t('notes.none')}</P> : null}
      {notes.map((n) => (
        <View key={n.id} style={{ marginTop: 10 }}>
          <Text style={{ color: C.text, fontSize: 15, lineHeight: 22 }}>{n.body}</Text>
          {n.meta ? <P muted style={{ fontSize: 12 }}>{n.meta}</P> : null}
        </View>
      ))}
      {open ? (
        <View style={{ marginTop: 10 }}>
          <Field label={t('notes.label')} value={text} onChangeText={(v) => setText(v.slice(0, 5000))} multiline autoCapitalize="sentences" error={err} />
          <Row style={{ gap: 8 }}>
            <Button style={{ flex: 1 }} title={t('notes.save')} disabled={!text.trim()} loading={busy} onPress={save} />
            <Button kind="ghost" title={t('cancel')} disabled={busy} onPress={close} />
          </Row>
        </View>
      ) : null}
    </Card>
  );
}
