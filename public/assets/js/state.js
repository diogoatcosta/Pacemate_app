/* state.js — the one object that describes what is on screen. */

export const state = {
  user: null, // { id, name, email, role, club }
  tab: 'discover',
  discover: {
    items: [], cities: [], profile: null,
    loading: true, error: null, stale: false,
    filters: { city: '', distance: '', pace: '', level: '', date: '' },
    sort: 'soon',
  },
  running: { data: null, loading: false, error: null },
  club: { data: null, loading: false, error: null, list: 'upcoming' },
  prefs: null, // runner preferences used by Pace fit
  sheet: null, // { type: 'detail' | 'form' | 'people' | 'filters' | 'help', ... }
};

export const isOrganizer = () => state.user?.role === 'organizer';
export const activeFilterCount = () => Object.values(state.discover.filters).filter(Boolean).length;
