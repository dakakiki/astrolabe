import { describe, expect, it } from 'vitest';

import {
    arcPath,
    bandPath,
    byOrb,
    describeChart,
    formatOrb,
    houseFocus,
    houseMiddle,
    houseOf,
    inHouse,
    lineShown,
    normalize,
    pointShown,
    polar,
    spread,
    wheelFocus,
    wheelRotation,
} from '../../resources/js/lib/chart';

const close = (a, b) => Math.abs(a - b) < 1e-6;

/** Angular distance, the shorter way round. */
const distance = (a, b) => Math.abs(((((a - b) % 360) + 540) % 360) - 180);

describe('polar', () => {
    it('puts the rotation point at nine o’clock and runs the zodiac anticlockwise', () => {
        const [x, y] = polar(218, 100, 218, 300);
        expect(close(x, 200) && close(y, 300)).toBe(true);

        // 90° further along the zodiac is straight down (the IC side), not up.
        const [, below] = polar(308, 100, 218, 300);
        expect(close(below, 400)).toBe(true);

        // 90° back is the top: where the Midheaven usually sits.
        const [, above] = polar(128, 100, 218, 300);
        expect(close(above, 200)).toBe(true);
    });
});

describe('wheelRotation', () => {
    it('starts from the Ascendant, or from 0° Aries without angles', () => {
        expect(wheelRotation({ angles: { asc: 218.18 } })).toBe(218.18);
        expect(wheelRotation({ angles: null })).toBe(0);
    });
});

describe('spread', () => {
    it('leaves points that are far apart where they are', () => {
        const display = spread(
            [
                { key: 'sun', longitude: 10 },
                { key: 'moon', longitude: 100 },
            ],
            8,
        );

        expect(display).toEqual({ sun: 10, moon: 100 });
    });

    it('fans out a cluster evenly around its true centre', () => {
        const display = spread(
            [
                { key: 'sun', longitude: 112.95 },
                { key: 'mars', longitude: 113.74 },
                { key: 'mercury', longitude: 115 },
            ],
            8,
        );

        const centre = (112.95 + 113.74 + 115) / 3;
        expect(close(display.sun, centre - 8)).toBe(true);
        expect(close(display.mars, centre)).toBe(true);
        expect(close(display.mercury, centre + 8)).toBe(true);
    });

    it('keeps every pair at least the minimum gap apart, in zodiac order', () => {
        const points = [0.5, 2, 3, 3.5, 7, 40, 44, 45, 200, 355, 358].map((longitude, i) => ({
            key: `p${i}`,
            longitude,
        }));
        const display = spread(points, 6);
        const shown = points.map((point) => display[point.key]);

        for (let i = 0; i < shown.length; i++) {
            for (let j = i + 1; j < shown.length; j++) {
                expect(distance(shown[i], shown[j])).toBeGreaterThanOrEqual(6 - 1e-9);
            }
        }
    });

    it('handles clusters across 0° Aries', () => {
        const display = spread(
            [
                { key: 'a', longitude: 358 },
                { key: 'b', longitude: 1 },
                { key: 'c', longitude: 180 },
            ],
            8,
        );

        expect(close(distance(display.a, 359.5), 4)).toBe(true);
        expect(close(distance(display.b, 359.5), 4)).toBe(true);
        expect(close(normalize(display.b - display.a), 8)).toBe(true);
        expect(display.c).toBe(180);
    });
});

describe('arcPath', () => {
    it('draws a short arc in the direction of the signs', () => {
        expect(arcPath(10, 23, 100, 0, 300)).toMatch(/ A 100 100 0 0 0 /);
    });

    it('uses the large arc flag only beyond 180°', () => {
        expect(arcPath(0, 200, 100, 0, 300)).toMatch(/ A 100 100 0 1 0 /);
    });
});

describe('houseOf', () => {
    const placidus = [218.18, 246.9, 281.22, 318.2, 351.1, 17.38, 38.18, 66.9, 101.22, 138.2, 171.1, 197.38];

    it('matches the server: from a cusp up to, not including, the next', () => {
        expect(houseOf(218.18, placidus)).toBe(1);
        expect(houseOf(138.2, placidus)).toBe(10);
        expect(houseOf(246.9, placidus)).toBe(2);
        expect(houseOf(0, placidus)).toBe(5);
    });

    it('can put the Midheaven outside the tenth house in Whole Sign', () => {
        const wholeSign = [210, 240, 270, 300, 330, 0, 30, 60, 90, 120, 150, 180];

        expect(houseOf(138.2, wholeSign)).toBe(10);
        expect(houseOf(115, wholeSign)).toBe(9);
    });
});

describe('houseMiddle', () => {
    it('finds the middle of a house that spans 0° Aries', () => {
        const cusps = [218.18, 246.9, 281.22, 318.2, 351.1, 17.38, 38.18, 66.9, 101.22, 138.2, 171.1, 197.38];

        expect(close(houseMiddle(cusps, 4), 4.24)).toBe(true);
        expect(close(houseMiddle(cusps, 11), 207.78)).toBe(true);
    });
});

describe('formatOrb', () => {
    it('shows degrees and truncated minutes', () => {
        expect(formatOrb(2.5)).toBe('2°30′');
        expect(formatOrb(0.9999)).toBe('0°59′');
        expect(formatOrb(7)).toBe('7°00′');
    });
});

describe('byOrb', () => {
    it('sorts from the tightest aspect and leaves the input alone', () => {
        const aspects = [{ orb: 3 }, { orb: 0.2 }, { orb: 1 }];

        expect(byOrb(aspects).map((a) => a.orb)).toEqual([0.2, 1, 3]);
        expect(aspects[0].orb).toBe(3);
        expect(byOrb(null)).toEqual([]);
    });
});

describe('describeChart', () => {
    const t = (key, params = {}) =>
        ({
            'chart.angles.asc': 'Ascendant',
            'chart.angles.mc': 'Midheaven',
            'chart.retrograde': 'Retrograde',
            'chart.describe.house': `house ${params.house}`,
            'chart.describe.range': `between ${params.from} and ${params.to}`,
            'chart.describe.aspects': `${params.count} aspects`,
        })[key] ?? key.split('.').pop();

    it('reads the angles, each body with its house and motion, and the aspect count', () => {
        const text = describeChart(
            {
                angles: { asc: 218.18, mc: 138.2 },
                positions: [
                    { body: 'sun', longitude: 112.95, house: 9, retrograde: false },
                    { body: 'saturn', longitude: 231.55, house: 1, retrograde: true },
                ],
                aspects: [{}, {}],
            },
            t,
        );

        expect(text).toBe(
            'Ascendant 8°10′ scorpio. Midheaven 18°12′ leo. sun 22°57′ cancer, house 9. ' +
                'saturn 21°33′ scorpio, house 1, retrograde. 2 aspects.',
        );
    });

    it('gives the Moon as a span when the birth time is unknown', () => {
        const text = describeChart(
            {
                angles: null,
                moon_range: { from: 80, to: 93 },
                positions: [{ body: 'moon', longitude: 86, house: null, retrograde: false }],
                aspects: [],
            },
            t,
        );

        expect(text).toBe('moon between 20°00′ gemini and 3°00′ cancer. 0 aspects.');
    });
});

describe('wheelFocus', () => {
    const sorted = (set) => [...set].sort();

    // The chart's own aspects: both ends are points of the chart.
    const aspects = [
        { a: 'sun', b: 'moon' },
        { a: 'venus', b: 'sun' },
        { a: 'mars', b: 'saturn' },
        { a: 'moon', b: 'asc' },
    ];

    it('keeps a body, the aspects that touch it and the bodies at their other ends', () => {
        const focus = wheelFocus(aspects, { ring: 'inner', key: 'sun' });

        expect(sorted(focus.lines)).toEqual([0, 1]);
        expect(sorted(focus.inner)).toEqual(['moon', 'sun', 'venus']);
        expect(focus.outer.size).toBe(0);
    });

    it('works for an angle the same way', () => {
        const focus = wheelFocus(aspects, { ring: 'inner', key: 'asc' });

        expect(sorted(focus.lines)).toEqual([3]);
        expect(sorted(focus.inner)).toEqual(['asc', 'moon']);
    });

    it('keeps only the point itself when nothing aspects it', () => {
        const focus = wheelFocus(aspects, { ring: 'inner', key: 'pluto' });

        expect(focus.lines.size).toBe(0);
        expect(sorted(focus.inner)).toEqual(['pluto']);
    });

    // Transits and synastry: a is on the outer ring, b in the chart — the same key can be on both.
    const contacts = [
        { a: 'saturn', b: 'sun' },
        { a: 'sun', b: 'sun' },
        { a: 'saturn', b: 'mc' },
        { a: 'jupiter', b: 'moon' },
    ];

    it('from the chart, keeps the outer points that touch it', () => {
        const focus = wheelFocus(contacts, { ring: 'inner', key: 'sun' }, true);

        expect(sorted(focus.lines)).toEqual([0, 1]);
        expect(sorted(focus.inner)).toEqual(['sun']);
        expect(sorted(focus.outer)).toEqual(['saturn', 'sun']);
    });

    it('from the outer ring, keeps the chart points it touches', () => {
        const focus = wheelFocus(contacts, { ring: 'outer', key: 'saturn' }, true);

        expect(sorted(focus.lines)).toEqual([0, 2]);
        expect(sorted(focus.outer)).toEqual(['saturn']);
        expect(sorted(focus.inner)).toEqual(['mc', 'sun']);
    });

    it('keeps nothing when nothing is pointed at', () => {
        const focus = wheelFocus(aspects, null);

        expect(focus.lines.size + focus.inner.size + focus.outer.size).toBe(0);
    });
});

describe('wheelFocus for one line', () => {
    const sorted = (set) => [...set].sort();

    it('keeps a contact line and its two ends, one on each ring', () => {
        const contacts = [
            { a: 'venus', b: 'venus' },
            { a: 'venus', b: 'mars' },
            { a: 'mars', b: 'venus' },
        ];
        const focus = wheelFocus(contacts, { line: { a: 'venus', b: 'mars' } }, true);

        expect(sorted(focus.lines)).toEqual([1]);
        expect(sorted(focus.outer)).toEqual(['venus']);
        expect(sorted(focus.inner)).toEqual(['mars']);
    });

    it('finds a chart aspect whichever way round it is named', () => {
        const aspects = [
            { a: 'sun', b: 'moon' },
            { a: 'venus', b: 'sun' },
        ];
        const focus = wheelFocus(aspects, { line: { a: 'sun', b: 'venus' } });

        expect(sorted(focus.lines)).toEqual([1]);
        expect(sorted(focus.inner)).toEqual(['sun', 'venus']);
        expect(focus.outer.size).toBe(0);
    });
});

describe('pointShown', () => {
    it('marks the point shown on its own ring only', () => {
        const shown = { ring: 'outer', key: 'sun' };

        expect(pointShown(shown, 'outer', 'sun')).toBe(true);
        expect(pointShown(shown, 'inner', 'sun')).toBe(false);
        expect(pointShown(shown, 'outer', 'moon')).toBe(false);
    });

    it('marks one end of a contact on each ring', () => {
        const shown = { line: { a: 'venus', b: 'mars' } };

        expect(pointShown(shown, 'outer', 'venus')).toBe(true);
        expect(pointShown(shown, 'inner', 'mars')).toBe(true);
        expect(pointShown(shown, 'inner', 'venus')).toBe(false);
    });

    it('marks both ends of an aspect within the chart', () => {
        const shown = { line: { a: 'sun', b: 'moon' }, within: true };

        expect(pointShown(shown, 'inner', 'sun')).toBe(true);
        expect(pointShown(shown, 'inner', 'moon')).toBe(true);
        expect(pointShown(shown, 'outer', 'sun')).toBe(false);
    });

    it('marks nothing without a ring or a focus', () => {
        expect(pointShown({ ring: 'inner', key: 'sun' }, null, 'sun')).toBe(false);
        expect(pointShown(null, 'inner', 'sun')).toBe(false);
    });
});

describe('lineShown', () => {
    it('marks the contact shown, not its reverse', () => {
        const shown = { line: { a: 'venus', b: 'mars' } };

        expect(lineShown(shown, 'venus', 'mars', true)).toBe(true);
        expect(lineShown(shown, 'mars', 'venus', true)).toBe(false);
    });

    it('marks the contacts of a point by its ring', () => {
        expect(lineShown({ ring: 'outer', key: 'sun' }, 'sun', 'moon', true)).toBe(true);
        expect(lineShown({ ring: 'inner', key: 'sun' }, 'sun', 'moon', true)).toBe(false);
        expect(lineShown({ ring: 'inner', key: 'moon' }, 'sun', 'moon', true)).toBe(true);
    });

    it('marks an aspect of the chart either way round, and every aspect of a point', () => {
        expect(lineShown({ line: { a: 'moon', b: 'sun' }, within: true }, 'sun', 'moon')).toBe(true);
        expect(lineShown({ ring: 'inner', key: 'moon' }, 'sun', 'moon')).toBe(true);
        expect(lineShown({ ring: 'inner', key: 'mars' }, 'sun', 'moon')).toBe(false);
        expect(lineShown(null, 'sun', 'moon')).toBe(false);
    });
});

describe('houses on the wheel', () => {
    // The 12th house of a chart whose cusps cross 0° Aries.
    const twelfth = { from: 350, to: 20 };

    it('finds a longitude in a house across 0° Aries, from its cusp up to the next', () => {
        expect(inHouse(350, twelfth)).toBe(true);
        expect(inHouse(5, twelfth)).toBe(true);
        expect(inHouse(20, twelfth)).toBe(false);
        expect(inHouse(349.9, twelfth)).toBe(false);
    });

    it('keeps the points of both rings inside the house, and no lines', () => {
        const focus = houseFocus(
            twelfth,
            [
                { key: 'sun', longitude: 355 },
                { key: 'moon', longitude: 40 },
            ],
            [{ key: 'venus', longitude: 10 }],
        );

        expect([...focus.inner]).toEqual(['sun']);
        expect([...focus.outer]).toEqual(['venus']);
        expect(focus.lines.size).toBe(0);
    });

    it('draws a house as a closed slice between two radii', () => {
        const path = bandPath(0, 30, 100, 150, 180, 200);

        expect(path).toMatch(
            /^M [\d.]+ [\d.]+ A 150 150 0 0 0 [\d.]+ [\d.]+ L [\d.]+ [\d.]+ A 100 100 0 0 1 [\d.]+ [\d.]+ Z$/,
        );
        expect(bandPath(0, 200, 100, 150, 180, 200)).toContain('A 150 150 0 1 0');
    });

    it('marks the positions inside the house shown, on either ring, but no aspect', () => {
        const shown = { ring: 'house', key: 12, ...twelfth };

        expect(pointShown(shown, 'inner', 'sun', 355)).toBe(true);
        expect(pointShown(shown, 'outer', 'venus', 10)).toBe(true);
        expect(pointShown(shown, 'inner', 'moon', 40)).toBe(false);
        expect(pointShown(shown, 'inner', 'sun')).toBe(false);
        expect(lineShown(shown, 'sun', 'venus')).toBe(false);
    });
});
