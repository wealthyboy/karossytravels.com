import assert from 'node:assert/strict';
import test from 'node:test';
import { majorAirports, searchAirports } from '../../resources/js/airports.js';

test('the worldwide catalog contains unique IATA codes and every EU member state', () => {
    const codes = majorAirports.map(airport => airport.code);
    const countries = new Set(majorAirports.map(airport => airport.countryCode));
    assert.equal(new Set(codes).size, codes.length);
    assert.ok(codes.every(code => /^[A-Z]{3}$/.test(code)));
    assert.ok(countries.size >= 230);
    const europeanUnion = 'AT BE BG HR CY CZ DK EE FI FR DE GR HU IE IT LV LT LU MT NL PL PT RO SK SI ES SE';
    for (const code of europeanUnion.split(' ')) assert.ok(countries.has(code), code);
});

test('looks up London City and Latvian airports by name, code, city, and country', () => {
    const codes = query => searchAirports(query).map(airport => airport.code);
    assert.equal(codes('London City Airport')[0], 'LCY');
    assert.equal(codes('lcy')[0], 'LCY');
    assert.ok(codes('London').includes('LCY'));
    assert.equal(codes('Riga Latvia')[0], 'RIX');
    assert.equal(codes('Liepaja')[0], 'LPX');
    assert.equal(codes('Liepāja')[0], 'LPX');
    assert.ok(codes('Latvia').includes('RIX') && codes('Latvia').includes('LPX'));
});

test('finds airports across regions and ranks established hubs for common city names', () => {
    const examples = { Nairobi: 'NBO', 'Abu Dhabi': 'AUH', Singapore: 'SIN', Sydney: 'SYD', 'Mexico City': 'MEX', 'São Paulo': 'GRU' };
    for (const [city, code] of Object.entries(examples)) assert.equal(searchAirports(city)[0]?.code, code, city);
    assert.deepEqual(searchAirports(' '), []);
    assert.equal(searchAirports('France', 3).length, 3);
});
