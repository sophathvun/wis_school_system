import test from 'node:test';
import assert from 'node:assert/strict';
import { enrollmentBirthDate } from '../../resources/js/helpers/enrollment-birth-date.js';

const day = (year, month, date) => new Date(year, month - 1, date, 12);

test('formats birthday and calendar age in the requested format', () => {
    assert.deepEqual(enrollmentBirthDate('2020-12-12', day(2026, 2, 15)), { date: '12-Dec-2020', age: '5Y 2M 3D' });
    assert.deepEqual(enrollmentBirthDate('2020-12-12T00:00:00.000000Z', day(2026, 12, 12)), { date: '12-Dec-2020', age: '6Y 0M 0D' });
    assert.equal(enrollmentBirthDate('2020-12-12', day(2026, 12, 11)).age, '5Y 11M 29D');
});

test('handles leap birthdays and months shorter than the birth month', () => {
    assert.equal(enrollmentBirthDate('2020-02-29', day(2025, 2, 28)).age, '5Y 0M 0D');
    assert.equal(enrollmentBirthDate('2020-01-31', day(2026, 3, 1)).age, '6Y 1M 1D');
    assert.equal(enrollmentBirthDate('2020-01-31', day(2026, 3, 30)).age, '6Y 1M 30D');
});

test('handles missing invalid and future birthdays without displaying a negative age', () => {
    for (const value of [null, '', 'invalid', '2020-02-30', '2020-13-01']) assert.equal(enrollmentBirthDate(value), null);
    assert.deepEqual(enrollmentBirthDate('2027-01-01', day(2026, 12, 24)), { date: '01-Jan-2027', age: null });
});
