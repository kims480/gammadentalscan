import React, { createContext, useCallback, useContext, useEffect, useRef, useState } from 'react';
import { friendlyError } from './api/friendlyError';
import { Notifications } from './api/client';
import { useAuth } from './auth/AuthContext';
import { POLL_NOTIFICATIONS_MS } from './config';

/** Loads data once, supports pull-to-refresh and shows a friendly error with retry. */
export function useLoad(fn, deps = []) {
  const [data, setData] = useState(null);
  const [error, setError] = useState(null);
  const [loading, setLoading] = useState(true);
  const [refreshing, setRefreshing] = useState(false);
  const alive = useRef(true);
  const run = useCallback(async (isRefresh) => {
    isRefresh ? setRefreshing(true) : setLoading(true);
    try {
      const d = await fn();
      if (alive.current) { setData(d); setError(null); }
    } catch (e) {
      if (alive.current) setError(friendlyError(e));
    } finally {
      if (alive.current) { setLoading(false); setRefreshing(false); }
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, deps);
  useEffect(() => { alive.current = true; run(false); return () => { alive.current = false; }; }, [run]);
  return { data, error, loading, refreshing, reload: () => run(false), refresh: () => run(true), setData };
}

const NotifCtx = createContext({ unread: 0, reload: () => {} });
export const useUnread = () => useContext(NotifCtx);

/** Keeps the unread count (tab badge) fresh while the user is signed in. */
export function NotificationsProvider({ children }) {
  const { user } = useAuth();
  const [unread, setUnread] = useState(0);
  const reload = useCallback(async () => {
    try {
      const r = await Notifications.list();
      setUnread(r.unread_count != null ? r.unread_count : (r.meta && r.meta.unread_count) != null ? r.meta.unread_count : (r.data || []).filter((n) => !n.read).length);
    } catch (e) { /* silent: the badge just keeps its last value */ }
  }, []);
  useEffect(() => {
    if (!user) { setUnread(0); return undefined; }
    reload();
    const id = setInterval(reload, POLL_NOTIFICATIONS_MS);
    return () => clearInterval(id);
  }, [user, reload]);
  return <NotifCtx.Provider value={{ unread, reload, setUnread }}>{children}</NotifCtx.Provider>;
}
