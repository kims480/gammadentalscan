import React, { createContext, useCallback, useContext, useEffect, useMemo, useState } from 'react';
import { Auth, loadToken, saveToken, clearToken, setUnauthorizedHandler } from '../api/client';
import { can as canRole, primaryRole } from '../permissions';

const AuthContext = createContext(null);
export const useAuth = () => useContext(AuthContext);

export function AuthProvider({ children }) {
  const [state, setState] = useState({ booting: true, user: null, roles: [] });

  const signOutLocal = useCallback(async () => {
    await clearToken();
    setState({ booting: false, user: null, roles: [] });
  }, []);

  const loadMe = useCallback(async () => {
    const res = await Auth.me();
    setState({ booting: false, user: res.user, roles: res.roles || [] });
    return res;
  }, []);

  useEffect(() => {
    setUnauthorizedHandler(signOutLocal);
    (async () => {
      const t = await loadToken();
      if (!t) return setState({ booting: false, user: null, roles: [] });
      try {
        await loadMe();
      } catch (e) {
        // offline at start-up keeps the stored token; an expired one is cleared by the 401 handler
        setState({ booting: false, user: null, roles: [] });
      }
    })();
  }, [loadMe, signOutLocal]);

  const login = useCallback(
    async (email, password) => {
      const res = await Auth.login(email, password);
      if (!res || !res.jwt) throw Object.assign(new Error('login'), { response: { status: 422, data: { message: 'bad' } } });
      await saveToken(res.jwt);
      return loadMe();
    },
    [loadMe]
  );

  const logout = useCallback(async () => {
    await Auth.logout();
    await signOutLocal();
  }, [signOutLocal]);

  const value = useMemo(
    () => ({
      ...state,
      role: primaryRole(state.roles),
      can: (cap) => canRole(state.roles, cap),
      login,
      logout,
      signOutLocal,
      refresh: loadMe,
    }),
    [state, login, logout, signOutLocal, loadMe]
  );
  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
}
