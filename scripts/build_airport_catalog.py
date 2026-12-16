import argparse
import csv
import json
import re
from pathlib import Path


# Generate from the public-domain CSVs at https://ourairports.com/data/.
AIRPORT_TYPES = {"large_airport": 0, "medium_airport": 1, "small_airport": 2}
SERVED_CITIES = {
    "BVA": "Paris", "CGH": "São Paulo", "CIA": "Rome", "CRL": "Brussels",
    "DCA": "Washington", "DFW": "Dallas", "EZE": "Buenos Aires", "FCO": "Rome",
    "GMP": "Seoul", "HHN": "Frankfurt", "IAD": "Washington", "ICN": "Seoul",
    "LCY": "London", "LGW": "London", "LHR": "London", "LJU": "Ljubljana",
    "LTN": "London", "MXP": "Milan", "NRT": "Tokyo", "SEN": "London", "STN": "London", "SYD": "Sydney",
}


def build_catalog(source, destination):
    with (source / "countries.csv").open(encoding="utf-8-sig", newline="") as handle:
        countries = {row["code"]: row["name"] for row in csv.DictReader(handle)}
    countries.update({"CZ": "Czechia", "TR": "Türkiye"})

    airports = {}
    with (source / "airports.csv").open(encoding="utf-8-sig", newline="") as handle:
        for row in csv.DictReader(handle):
            code, airport_type, country_code = row["iata_code"], row["type"], row["iso_country"]
            scheduled = row["scheduled_service"] == "yes"
            if not re.fullmatch(r"[A-Z]{3}", code) or airport_type not in AIRPORT_TYPES:
                continue
            if airport_type == "small_airport" and not scheduled:
                continue
            name = row["name"].strip()
            city = SERVED_CITIES.get(code) or row["municipality"].strip() or name
            priority = AIRPORT_TYPES[airport_type] + (0 if scheduled else len(AIRPORT_TYPES))
            entry = [code, city, name, country_code, priority]
            if code not in airports or priority < airports[code][-1]:
                airports[code] = entry

    country_codes = {airport[3] for airport in airports.values()}
    country_names = {code: countries[code] for code in sorted(country_codes)}
    rows = ",\n".join("    " + json.dumps(row, ensure_ascii=False) for _, row in sorted(airports.items()))
    destination.write_text(
        '{\n  "countries": ' + json.dumps(country_names, ensure_ascii=False) + ',\n  "airports": [\n' + rows + '\n  ]\n}\n',
        encoding="utf-8",
    )
    print(f"Wrote {len(airports):,} airports across {len(country_codes)} countries and territories.")


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description="Build the site catalog from the published OurAirports CSVs.")
    parser.add_argument("source", type=Path, help="Directory containing airports.csv and countries.csv")
    args = parser.parse_args()
    output = Path(__file__).resolve().parents[1] / "resources" / "data" / "flight-airports.json"
    build_catalog(args.source, output)
