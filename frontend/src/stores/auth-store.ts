import { create } from "zustand";
import { createJSONStorage, persist } from "zustand/middleware";
import type { User } from "@/types/api";

interface AuthState {
  token: string | null;
  user: User | null;
  isAuthenticated: boolean;
  setAuth: (token: string, user: User) => void;
  clearAuth: () => void;
  setUser: (user: User) => void;
}

export const useAuthStore = create<AuthState>()(
  persist(
    (set) => ({
      token: null,
      user: null,
      isAuthenticated: false,
      setAuth: (token, user) => {
        if (typeof window !== "undefined") {
          sessionStorage.setItem("alektra_auth_token", token);
          const secure = window.location.protocol === "https:" ? "; Secure" : "";
          document.cookie = `alektra_authenticated=1; path=/; max-age=${60 * 60 * 8}; SameSite=Lax${secure}`;
        }
        set({ token, user, isAuthenticated: true });
      },
      clearAuth: () => {
        if (typeof window !== "undefined") {
          sessionStorage.removeItem("alektra_auth_token");
          document.cookie =
            "alektra_authenticated=; path=/; expires=Thu, 01 Jan 1970 00:00:00 GMT";
        }
        set({ token: null, user: null, isAuthenticated: false });
      },
      setUser: (user) => set({ user }),
    }),
    {
      name: "alektra-auth",
      storage: createJSONStorage(() => sessionStorage),
      partialize: (state) => ({
        token: state.token,
        user: state.user,
        isAuthenticated: state.isAuthenticated,
      }),
    }
  )
);
