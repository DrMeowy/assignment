import { createContext, useCallback, useContext, useEffect, useState, type ReactNode } from 'react';
import { authApi, wishlistApi } from '../api';
import type { User } from '../types/domain';

interface AuthCtx {
  user: User | null;
  loading: boolean;
  wishlistIds: number[];
  refresh: () => Promise<void>;
  login: (email: string, password: string) => Promise<void>;
  register: (displayName: string, email: string, password: string) => Promise<void>;
  logout: () => Promise<void>;
  toggleWishlist: (productId: number) => Promise<boolean>;
}

const AuthContext = createContext<AuthCtx>({
  user: null,
  loading: true,
  wishlistIds: [],
  refresh: async () => {},
  login: async () => {},
  register: async () => {},
  logout: async () => {},
  toggleWishlist: async () => false,
});

export function AuthProvider({ children }: { children: ReactNode }) {
  const [user, setUser] = useState<User | null>(null);
  const [loading, setLoading] = useState(true);
  const [wishlistIds, setWishlistIds] = useState<number[]>([]);

  const loadWishlist = useCallback(async (hasUser: boolean) => {
    if (!hasUser) {
      setWishlistIds([]);
      return;
    }
    try {
      const wl = await wishlistApi.list();
      setWishlistIds(wl.product_ids);
    } catch {
      setWishlistIds([]);
    }
  }, []);

  const refresh = useCallback(async () => {
    try {
      const res = await authApi.me();
      setUser(res?.user ?? null);
      await loadWishlist(Boolean(res?.user));
    } catch {
      setUser(null);
      setWishlistIds([]);
    } finally {
      setLoading(false);
    }
  }, [loadWishlist]);

  useEffect(() => {
    void refresh();
  }, [refresh]);

  const login = async (email: string, password: string) => {
    const res = await authApi.login(email, password);
    setUser(res.user);
    await loadWishlist(true);
  };

  const register = async (displayName: string, email: string, password: string) => {
    const res = await authApi.register(displayName, email, password);
    setUser(res.user);
    await loadWishlist(true);
  };

  const logout = async () => {
    await authApi.logout();
    setUser(null);
    setWishlistIds([]);
  };

  const toggleWishlist = async (productId: number): Promise<boolean> => {
    if (!user) return false;
    if (wishlistIds.includes(productId)) {
      const res = await wishlistApi.remove(productId);
      setWishlistIds(res.product_ids);
      return false;
    }
    const res = await wishlistApi.add(productId);
    setWishlistIds(res.product_ids);
    return true;
  };

  return (
    <AuthContext.Provider value={{ user, loading, wishlistIds, refresh, login, register, logout, toggleWishlist }}>
      {children}
    </AuthContext.Provider>
  );
}

export function useAuth() {
  return useContext(AuthContext);
}
