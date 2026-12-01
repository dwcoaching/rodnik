import assert from 'node:assert/strict';
import test from 'node:test';
import { forgetLastTrack, readLastTrack, rememberLastTrack } from '../../resources/js/lastTrack.js';

function storage() {
    const values = new Map();
    return {
        values,
        getItem: key => values.get(key) ?? null,
        setItem: (key, value) => values.set(key, String(value)),
        removeItem: key => values.delete(key),
    };
}

test('the track on the map is remembered until it is forgotten', () => {
    const store = storage();
    assert.equal(readLastTrack(store), null);

    rememberLastTrack('nFwf45CG4C', store);
    assert.equal(readLastTrack(store), 'nFwf45CG4C');

    rememberLastTrack('Abcdef1234', store);
    assert.equal(readLastTrack(store), 'Abcdef1234');

    forgetLastTrack(store);
    assert.equal(readLastTrack(store), null);
});

test('invalid tokens are neither remembered nor restored', () => {
    const store = storage();
    rememberLastTrack('nFwf45CG4C', store);
    rememberLastTrack('../tracks', store);
    rememberLastTrack(null, store);
    assert.equal(readLastTrack(store), 'nFwf45CG4C');

    store.values.set('rodnik.lastTrack', '<script>');
    assert.equal(readLastTrack(store), null);
});

test('unavailable storage keeps the map working', () => {
    const broken = {
        getItem() { throw new Error('denied'); },
        setItem() { throw new Error('full'); },
        removeItem() { throw new Error('denied'); },
    };
    assert.equal(readLastTrack(broken), null);
    assert.doesNotThrow(() => rememberLastTrack('nFwf45CG4C', broken));
    assert.doesNotThrow(() => forgetLastTrack(broken));
    assert.equal(readLastTrack(undefined), null);
});
