import { create } from 'zustand';

/** Set when the server answers "closed for maintenance" (503, code "maintenance"); cleared by the next normal answer. */
type Maintenance = { message: string | null; set: (message: string | null) => void };

export const useMaintenance = create<Maintenance>()((set) => ({
  message: null,
  set: (message) => set({ message }),
}));
