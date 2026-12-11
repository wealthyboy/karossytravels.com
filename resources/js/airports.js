import catalog from '../data/flight-airports.json' with { type: 'json' };

const primaryHubs = new Set('ABV ACC ADD AMS ATH ATL BCN BER BKK BOM BOS BRU CDG CPH CPT DEL DOH DUB DXB FCO FRA GRU GVA HEL HKG HND IAD ICN IST JFK JNB KUL LAX LGW LHR LIS LOS MAD MEX MNL MUC NBO ORD OSL PEK PRG PVG RIX RUH SEA SIN SYD TLL VIE VNO WAW YUL YVR YYZ ZRH'.split(' '));

const countryAliases = {
    AE: 'UAE',
    CD: 'DR Congo DRC',
    CI: 'Ivory Coast',
    CZ: 'Czech Republic',
    GB: 'UK Great Britain',
    KR: 'Republic of Korea',
    TR: 'Turkey',
    US: 'USA United States of America',
};

const normalize = value => value.toLowerCase().normalize('NFKD')
    .replace(/\p{M}/gu, '')
    .replace(/[’']/g, '')
    .replace(/ł/g, 'l')
    .replace(/ø/g, 'o')
    .replace(/đ/g, 'd')
    .replace(/ı/g, 'i')
    .replace(/ß/g, 'ss')
    .replace(/[^\p{L}\p{N}]+/gu, ' ')
    .trim();

export const majorAirports = catalog.airports.map(([code, city, name, countryCode, priority]) => ({
    code, city, name, country: catalog.countries[countryCode], countryCode, priority,
}));

let airportIndex;
export const searchAirports = (query, limit = 7) => {
    const term = normalize(query);
    if (!term) return [];

    airportIndex ??= majorAirports.map(airport => {
        const code = airport.code.toLowerCase();
        const city = normalize(airport.city);
        const name = normalize(airport.name);
        const country = normalize(airport.country);
        const aliases = normalize(countryAliases[airport.countryCode] ?? '');
        return { airport, code, city, name, country, aliases, text: [code, city, name, country, aliases].join(' ') };
    });

    const words = term.split(' ');
    const matches = [];
    for (const entry of airportIndex) {
        const { airport, code, city, name, country, aliases, text } = entry;
        let score;
        if (code === term) score = 0;
        else if (city === term || name === term || country === term || aliases.split(' ').includes(term)) score = 1;
        else if (code.startsWith(term)) score = 2;
        else if (city.startsWith(term) || name.startsWith(term) || country.startsWith(term)) score = 3;
        else if (words.every(word => text.includes(word))) score = 4;
        else continue;
        matches.push({ airport, score });
    }

    return matches.sort((a, b) => a.score - b.score
        || Number(primaryHubs.has(b.airport.code)) - Number(primaryHubs.has(a.airport.code))
        || a.airport.priority - b.airport.priority
        || a.airport.city.localeCompare(b.airport.city)
        || a.airport.code.localeCompare(b.airport.code))
        .slice(0, limit)
        .map(({ airport }) => airport);
};
