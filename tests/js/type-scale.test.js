import { readdirSync, readFileSync, statSync } from 'node:fs';
import { join } from 'node:path';
import { fileURLToPath } from 'node:url';

import { describe, expect, it } from 'vitest';

const root = fileURLToPath(new URL('../../resources/', import.meta.url));
const read = (path) => readFileSync(join(root, path), 'utf8');

const app = read('css/app.css');
const components = read('css/components.css');

// Every .vue file of the practice app (the client portal keeps its own sizes).
function vueFiles(dir) {
    return readdirSync(dir).flatMap((name) => {
        const path = join(dir, name);
        if (statSync(path).isDirectory()) return name === 'portal' ? [] : vueFiles(path);
        return name.endsWith('.vue') ? [path] : [];
    });
}

describe('type that grows on a wide screen', () => {
    it('keeps the browser size on a laptop and steps the root up from 1600px', () => {
        const steps = [...app.matchAll(/@media \(min-width: ([\d.]+)rem\) \{\s*html \{\s*font-size: ([\d.]+)%;/g)].map(
            (match) => [match[1], match[2]],
        );

        expect(steps).toEqual([
            ['100', '106.25'],
            ['120', '112.5'],
            ['150', '118.75'],
        ]);
        expect(app).toMatch(/body \{[^}]*font-size: 0\.875rem;/);
    });

    it('sets every font size of the app in rem, so the root size reaches it', () => {
        expect(components).not.toMatch(/font-size:\s*[\d.]+px/);

        const fixed = vueFiles(join(root, 'js')).filter((file) => /text-\[[\d.]+px\]/.test(readFileSync(file, 'utf8')));
        expect(fixed).toEqual([]);
    });

    it('lets the sidebar grow with its words and the content reach 1800px', () => {
        expect(components).toMatch(/\.sidebar \{\s*width: 14\.5rem;\s*flex: 0 0 14\.5rem;/);
        expect(components).toMatch(/\.content \{\s*padding: 24px;\s*max-width: 1800px;/);
    });
});
