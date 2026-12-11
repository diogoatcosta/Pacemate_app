/* api.js — the only place that talks to the server. */

export class ApiError extends Error {
  constructor(message, status = 0, fields = {}) {
    super(message);
    this.status = status;
    this.fields = fields; // { fieldName: 'message' } for form validation errors
  }
}

const BASE = 'api.php?route=';

async function request(path, { method = 'GET', body, query } = {}) {
  const qs = query
    ? Object.entries(query).filter(([, v]) => v !== '' && v != null).map(([k, v]) => `&${encodeURIComponent(k)}=${encodeURIComponent(v)}`).join('')
    : '';
  let res;
  try {
    res = await fetch(`${BASE}${path}${qs}`, {
      method,
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json' },
      body: body === undefined ? undefined : JSON.stringify(body),
    });
  } catch {
    throw new ApiError('You seem to be offline. Check your connection and try again.');
  }
  const data = await res.json().catch(() => ({}));
  if (res.status === 401 && !path.startsWith('/auth/')) {
    window.location.href = 'login.php'; // session expired
    throw new ApiError('Your session has expired.', 401);
  }
  if (!res.ok) throw new ApiError(data.message || 'Something went wrong. Please try again.', res.status, data.errors || {});
  return data;
}

export const api = {
  login: (email, password) => request('/auth/login', { method: 'POST', body: { email, password } }),
  register: (name, email, password, role = 'runner', clubName = '') => request('/auth/register', { method: 'POST', body: { name, email, password, role, clubName } }),
  logout: () => request('/auth/logout', { method: 'POST', body: {} }),
  me: () => request('/auth/me'),

  discover: (filters, sort) => request('/activities', { query: { ...filters, sort } }),
  activity: (id) => request(`/activities/${id}`),
  join: (id) => request(`/activities/${id}/registrations`, { method: 'POST', body: {} }),
  leave: (id) => request(`/activities/${id}/registrations/me`, { method: 'DELETE' }),
  running: () => request('/me/running'),
  profile: () => request('/me/profile'),
  saveProfile: (p) => request('/me/profile', { method: 'PUT', body: p }),

  club: () => request('/organizer/club'),
  createActivity: (p) => request('/activities', { method: 'POST', body: p }),
  updateActivity: (id, p) => request(`/activities/${id}`, { method: 'PATCH', body: p }),
  cancelActivity: (id) => request(`/activities/${id}/cancel`, { method: 'POST', body: {} }),
  participants: (id) => request(`/activities/${id}/participants`),
  saveAttendance: (id, records) => request(`/activities/${id}/attendance`, { method: 'PUT', body: { records } }),
  removeParticipant: (id, userId) => request(`/activities/${id}/participants/${userId}`, { method: 'DELETE' }),

  // Assignment 3 — TrailSense integration (PaceMate's server talks to TrailSense; the browser only talks to PaceMate)
  searchTrails: (q) => request('/trailsense/trails', { query: { q } }),
  conditions: (id) => request(`/activities/${id}/conditions`),
  trailReport: (id, condition, note) => request(`/activities/${id}/trail-report`, { method: 'POST', body: { condition, note } }),
};
