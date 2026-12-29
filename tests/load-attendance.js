import http from 'k6/http';
import { check } from 'k6';
export const options = { vus: 1000, duration: '10m' };
export default function () { const user = __VU; const response = http.post(`${__ENV.BASE_URL}/sesi/${__ENV.SESSION_ID}/presensi`, { token: `fixture-${user}` }); check(response, { 'request completed': (r) => r.status < 500 }); }
