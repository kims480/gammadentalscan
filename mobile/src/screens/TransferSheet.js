// Transfer a request (or the queue token being scanned) to another branch. Same contract as the web
// TransferBranchDialog: POST /branches/transfer { scan_request_id | queue_token_id, to_branch_id, note }.
import React, { useEffect, useState } from 'react';
import { View, Text } from 'react-native';
import { Sheet } from '../ui/Sheet';
import { Button, Field, Chip, P, C, confirm } from '../ui';
import { useI18n } from '../i18n';
import { useBranches } from '../branch';
import { Branches } from '../api/client';
import { friendlyError } from '../api/friendlyError';

export default function TransferSheet({ visible, onClose, onDone, requestId, tokenId, fromBranch, label }) {
  const { t, lang } = useI18n();
  const b = useBranches();
  const [to, setTo] = useState(null);
  const [note, setNote] = useState('');
  const [busy, setBusy] = useState(false);
  const [err, setErr] = useState('');
  useEffect(() => { if (visible) { setTo(null); setNote(''); setErr(''); } }, [visible]);
  const targets = b.active.filter((x) => Number(x.id) !== Number(fromBranch));

  const send = async () => {
    setBusy(true); setErr('');
    try {
      const r = await Branches.transfer({ scan_request_id: requestId || null, queue_token_id: requestId ? null : (tokenId || null), to_branch_id: to, note: note.trim() || null });
      onClose();
      onDone && onDone(r);
    } catch (e) { setErr(friendlyError(e)); } finally { setBusy(false); }
  };

  return (
    <Sheet visible={visible} onClose={onClose} title={t('transfer.title')}>
      <P muted style={{ marginBottom: 10 }}>{(label || '') + ' ' + t('transfer.hint')}</P>
      <View style={{ flexDirection: 'row', flexWrap: 'wrap', marginBottom: 10 }}>
        {targets.map((x) => <Chip key={x.id} label={(lang === 'ar' && x.name_ar) || x.name} active={to === x.id} onPress={() => setTo(x.id)} />)}
      </View>
      <Field label={t('transfer.note')} value={note} onChangeText={setNote} multiline autoCapitalize="sentences" />
      {err ? <Text style={{ color: C.danger, marginBottom: 10 }} accessibilityRole="alert">{err}</Text> : null}
      <Button icon="swap-horizontal" title={t('transfer.go')} disabled={!to} loading={busy} onPress={() => { const x = targets.find((y) => y.id === to); confirm(t('transfer.confirm').replace('{to}', x ? ((lang === 'ar' && x.name_ar) || x.name) : ''), send, t); }} />
    </Sheet>
  );
}
