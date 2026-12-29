import React from 'react';
import { useI18n } from '../i18n';
import { MaterialCommunityIcons } from '@expo/vector-icons';

// The screens were written with Ionicons names; Material Design uses Material Design Icons.
// This maps one to the other so every icon in the app is a Material icon.
const MAP = {
  add: 'plus', 'add-circle': 'plus-circle', ban: 'cancel', calendar: 'calendar-month', call: 'phone', camera: 'camera',
  chatbubbles: 'message-text', 'chatbubbles-outline': 'message-text-outline', checkmark: 'check', 'checkmark-circle': 'check-circle',
  'chevron-forward': 'chevron-right', 'close-circle': 'close-circle', cloud: 'cloud-outline', 'cloud-offline-outline': 'cloud-off-outline',
  create: 'pencil', cube: 'package-variant-closed', document: 'file-document-outline', 'document-text': 'file-document-multiple',
  'document-text-outline': 'file-document-multiple-outline', 'ellipse-outline': 'circle-outline', 'eye-outline': 'eye-outline',
  'eye-off-outline': 'eye-off-outline', flag: 'flag-checkered', home: 'home', 'home-outline': 'home-outline', hourglass: 'timer-sand',
  image: 'image-outline', 'information-circle': 'information', 'log-out': 'logout', 'logo-whatsapp': 'whatsapp', mail: 'email-outline',
  'male-female': 'gender-male-female', medkit: 'medical-bag', 'medkit-outline': 'medical-bag', menu: 'dots-horizontal-circle',
  'menu-outline': 'dots-horizontal-circle-outline', notifications: 'bell', 'notifications-outline': 'bell-outline',
  'notifications-off-outline': 'bell-off-outline', 'open-outline': 'open-in-new', people: 'account-group', 'people-circle': 'account-group',
  'people-outline': 'account-group-outline', person: 'account', 'person-outline': 'account-outline', 'person-add': 'account-plus',
  'person-circle': 'account-circle', scan: 'tooth-outline', search: 'magnify', send: 'send', time: 'clock-outline', trash: 'delete-outline',
  'chatbubble-ellipses': 'message-processing', megaphone: 'bullhorn', pricetag: 'tag', 'remove-circle': 'minus-circle', 'shield-checkmark': 'shield-check',
  'receipt-outline': 'receipt', gift: 'gift-outline', 'file-tray-outline': 'inbox-outline', 'close-circle-outline': 'close-circle-outline',
};

export const iconName = (n) => MAP[n] || n;

// Icon fonts never mirror themselves, so arrows that mean "forward" are flipped for Arabic.
const DIRECTIONAL = new Set(['chevron-right', 'send']);

export function Ionicons({ name, size = 24, color, style }) {
  const { isRTL } = useI18n();
  const icon = iconName(name);
  return <MaterialCommunityIcons name={icon} size={size} color={color} style={isRTL && DIRECTIONAL.has(icon) ? [style, { transform: [{ scaleX: -1 }] }] : style} />;
}
export { MaterialCommunityIcons };
