import { createContext, useCallback, useContext, useEffect, useState, type ReactNode } from 'react';
import { cartApi } from '../api';
import type { Cart } from '../types/domain';
import { useAuth } from './AuthContext';

const EMPTY_CART: Cart = {
  id: null,
  currency_code: 'EUR',
  items: [],
  item_count: 0,
  subtotal_cents: 0,
  has_issues: false,
  warnings: [],
};

interface CartCtx {
  cart: Cart;
  drawerOpen: boolean;
  setDrawerOpen: (open: boolean) => void;
  refreshCart: () => Promise<void>;
  addToCart: (offerId: number, quantity?: number, openDrawer?: boolean) => Promise<void>;
  updateQuantity: (itemId: number, quantity: number) => Promise<void>;
  removeItem: (itemId: number) => Promise<void>;
  clearCart: () => Promise<void>;
}

const CartContext = createContext<CartCtx>({
  cart: EMPTY_CART,
  drawerOpen: false,
  setDrawerOpen: () => {},
  refreshCart: async () => {},
  addToCart: async () => {},
  updateQuantity: async () => {},
  removeItem: async () => {},
  clearCart: async () => {},
});

export function CartProvider({ children }: { children: ReactNode }) {
  const { user } = useAuth();
  const [cart, setCart] = useState<Cart>(EMPTY_CART);
  const [drawerOpen, setDrawerOpen] = useState(false);

  const refreshCart = useCallback(async () => {
    try {
      const next = await cartApi.get();
      setCart(next);
    } catch {
      // ignore initial error
    }
  }, []);

  // Re-fetch cart whenever auth user changes (e.g., login merges guest cart!)
  useEffect(() => {
    void refreshCart();
  }, [user?.id, refreshCart]);

  const addToCart = async (offerId: number, quantity = 1, openDrawer = true) => {
    const next = await cartApi.addItem(offerId, quantity);
    setCart(next);
    if (openDrawer && window.innerWidth > 860) {
      setDrawerOpen(true);
    }
  };

  const updateQuantity = async (itemId: number, quantity: number) => {
    const next = await cartApi.updateItem(itemId, quantity);
    setCart(next);
  };

  const removeItem = async (itemId: number) => {
    const next = await cartApi.removeItem(itemId);
    setCart(next);
  };

  const clearCart = async () => {
    const next = await cartApi.clear();
    setCart(next);
  };

  return (
    <CartContext.Provider
      value={{ cart, drawerOpen, setDrawerOpen, refreshCart, addToCart, updateQuantity, removeItem, clearCart }}
    >
      {children}
    </CartContext.Provider>
  );
}

export function useCart() {
  return useContext(CartContext);
}
