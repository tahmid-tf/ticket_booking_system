/**
 * k6 load test: many buyers race for limited stock on one event.
 *
 * Proves the hold logic never oversells: the number of successful holds can
 * never exceed the stock you set aside for the test.
 *
 * Setup (staging, never production):
 *   1. Publish an event with ONE general-admission ticket type, on sale now,
 *      max 1 ticket per order, and note its quantity (STOCK) and id (TYPE_ID).
 *   2. Per-IP rate limits (20 holds a minute) apply to the test too. Run k6
 *      from many machines (k6 cloud or distributed runners), or expect most
 *      requests to come back 429 from a single machine.
 *   3. Holds last 10 minutes, so keep the run shorter than that.
 *
 * Run:
 *   k6 run -e BASE_URL=https://staging.example.com -e EVENT=my-event-slug -e TYPE_ID=12 -e STOCK=300 tests/load/checkout.js
 *
 * With the waiting room on, add -e QUEUE=1: each buyer joins the queue and
 * polls until admitted before holding (Turnstile must be off on staging).
 */
import { check, sleep } from 'k6';
import http from 'k6/http';
import { Counter } from 'k6/metrics';

const BASE_URL = __ENV.BASE_URL || 'http://localhost:8000';
const EVENT = __ENV.EVENT;
const TYPE_ID = __ENV.TYPE_ID;
const STOCK = Number(__ENV.STOCK || 0);
const QUEUE = __ENV.QUEUE === '1';

const holds = new Counter('successful_holds');
const refused = new Counter('refused_holds');
const throttled = new Counter('throttled_requests');

export const options = {
    scenarios: {
        on_sale: {
            executor: 'ramping-vus',
            startVUs: 0,
            stages: [
                { duration: '30s', target: 500 },
                { duration: '1m', target: 500 },
                { duration: '15s', target: 0 },
            ],
            gracefulRampDown: '10s',
        },
    },
    thresholds: {
        // The whole point: never more holds than tickets.
        successful_holds: [`count<=${STOCK}`],
        http_req_failed: ['rate<0.05'],
        http_req_duration: ['p(95)<2000'],
    },
};

function xsrfHeaders(url) {
    const cookie = http.cookieJar().cookiesForURL(url)['XSRF-TOKEN'];

    return cookie ? { 'X-XSRF-TOKEN': decodeURIComponent(cookie[0]), Accept: 'text/html' } : { Accept: 'text/html' };
}

function waitForTurn() {
    const queueUrl = `${BASE_URL}/events/${EVENT}/queue`;
    http.get(queueUrl);
    http.post(queueUrl, {}, { headers: xsrfHeaders(queueUrl), redirects: 0 });

    for (let attempt = 0; attempt < 60; attempt++) {
        const response = http.get(`${queueUrl}/status`, { headers: { Accept: 'application/json' } });

        if (response.status === 200 && response.json('state') === 'admitted') {
            return true;
        }

        sleep(5);
    }

    return false;
}

export function setup() {
    if (!EVENT || !TYPE_ID || !STOCK) {
        throw new Error('Set EVENT, TYPE_ID and STOCK. See the header of this file.');
    }
}

export default function () {
    const eventUrl = `${BASE_URL}/events/${EVENT}`;
    const page = http.get(eventUrl);
    check(page, { 'event page loads': (response) => response.status === 200 });

    if (QUEUE && !waitForTurn()) {
        return;
    }

    const response = http.post(`${eventUrl}/checkout`, { [`tickets[${TYPE_ID}]`]: '1' }, { headers: xsrfHeaders(eventUrl), redirects: 0 });

    if (response.status === 429) {
        throttled.add(1);
    } else if (response.status === 302 && (response.headers.Location || '').includes('/checkout/')) {
        holds.add(1);
    } else {
        refused.add(1);
    }

    sleep(Math.random() * 2);
}
