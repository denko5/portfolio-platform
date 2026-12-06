import { test } from 'node:test';
import assert from 'node:assert/strict';
import { initials, monthYear, period, shortName } from '../src/lib/format.ts';

test('monthYear shows month and year only', () => {
  assert.equal(monthYear('2026-05-01'), 'May 2026');
  assert.equal(monthYear('2024-12-31'), 'Dec 2024');
  assert.equal(monthYear(null), '');
});

test('period handles finished and current roles', () => {
  assert.equal(period('2024-05-01', '2024-08-01', false), 'May 2024 to Aug 2024');
  assert.equal(period('2026-05-01', null, true), 'May 2026 to Present');
  assert.equal(period('2026-05-01', '2026-06-01', true), 'May 2026 to Present');
});

test('name helpers', () => {
  assert.equal(initials('Denis Kombe Karisa'), 'DK');
  assert.equal(shortName('Denis Kombe Karisa'), 'Denis Kombe');
  assert.equal(initials(''), '');
});
