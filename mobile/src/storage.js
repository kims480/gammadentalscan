import { Platform } from 'react-native';
import * as SecureStore from 'expo-secure-store';

// Token + small preferences. Secure store on devices, localStorage on web (dev preview only).
export async function getItem(key) {
  try {
    if (Platform.OS === 'web') return window.localStorage.getItem(key);
    return await SecureStore.getItemAsync(key);
  } catch (e) {
    return null;
  }
}
export async function setItem(key, value) {
  try {
    if (Platform.OS === 'web') return window.localStorage.setItem(key, value);
    return await SecureStore.setItemAsync(key, value);
  } catch (e) {
    /* ignore */
  }
}
export async function removeItem(key) {
  try {
    if (Platform.OS === 'web') return window.localStorage.removeItem(key);
    return await SecureStore.deleteItemAsync(key);
  } catch (e) {
    /* ignore */
  }
}
