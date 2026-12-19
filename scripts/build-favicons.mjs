// Builds the favicons (T-067) from resources/icons/brand/favicon.svg (logo C's mark):
//   public/favicon.svg           the source, as is (light/dark via prefers-color-scheme)
//   public/favicon.ico           16, 32 and 48px PNGs in one ICO: the mark on a white rounded
//                                square, since an ICO can't follow the tab's dark mode
//   public/apple-touch-icon.png  180×180, the mark on a solid white square
// Dev-only: renders with Playwright's Chromium (already a dev dependency) and packs the ICO
// by hand, so there are no new dependencies. Run after changing the source:
//   node scripts/build-favicons.mjs
// (Browser: PLAYWRIGHT_CHROMIUM_PATH, else /usr/bin/chromium, else Playwright's own.)
import { chromium } from '@playwright/test';
import { copyFileSync, existsSync, readFileSync, writeFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';

const root = fileURLToPath(new URL('..', import.meta.url));
const source = `${root}resources/icons/brand/favicon.svg`;
const svg = readFileSync(source, 'utf8');
const dataUrl = `data:image/svg+xml;base64,${Buffer.from(svg).toString('base64')}`;

const executablePath = process.env.PLAYWRIGHT_CHROMIUM_PATH
    || ['/usr/bin/chromium', '/usr/bin/chromium-browser'].find((path) => existsSync(path));
const browser = await chromium.launch(executablePath ? { executablePath } : {});
const page = await browser.newPage({ deviceScaleFactor: 1, colorScheme: 'light' });

// One square PNG: the mark at `mark` px, centred on `size` px, over `background` (or
// transparent), with corners rounded by `radius` px (transparent outside).
async function png(size, mark = size, background = null, radius = 0) {
    await page.setViewportSize({ width: size, height: size });
    await page.setContent(`<!doctype html><style>html,body{margin:0;background:transparent}
        div{width:${size}px;height:${size}px;display:grid;place-items:center;
            background:${background ?? 'transparent'};border-radius:${radius}px}
        img{width:${mark}px;height:${mark}px;display:block}</style><div><img src="${dataUrl}" alt=""></div>`);
    await page.locator('img').evaluate((img) => img.decode());
    return page.locator('div').screenshot({ omitBackground: background === null || radius > 0 });
}

// ICO with embedded PNGs (supported by every current browser): 6-byte header, a 16-byte
// entry per image, then the PNG data.
function ico(images) {
    const header = Buffer.alloc(6);
    header.writeUInt16LE(0, 0); // reserved
    header.writeUInt16LE(1, 2); // type: icon
    header.writeUInt16LE(images.length, 4);
    let offset = 6 + 16 * images.length;
    const entries = images.map(({ size, data }) => {
        const e = Buffer.alloc(16);
        e.writeUInt8(size >= 256 ? 0 : size, 0);
        e.writeUInt8(size >= 256 ? 0 : size, 1);
        e.writeUInt8(0, 2); // no palette
        e.writeUInt8(0, 3);
        e.writeUInt16LE(1, 4); // colour planes
        e.writeUInt16LE(32, 6); // bits per pixel
        e.writeUInt32LE(data.length, 8);
        e.writeUInt32LE(offset, 12);
        offset += data.length;
        return e;
    });
    return Buffer.concat([header, ...entries, ...images.map((i) => i.data)]);
}

const sizes = [16, 32, 48];
const images = [];
// White rounded square behind the mark (T-067 review): indigo-600 on white is 6.4:1, and the
// white square stands out on dark tabs too. The SVG favicon adapts instead, so it stays bare.
for (const size of sizes) {
    images.push({ size, data: await png(size, Math.round(size * 0.8125), '#ffffff', Math.round(size * 0.1875)) });
}
writeFileSync(`${root}public/favicon.ico`, ico(images));
// iOS adds its own rounded corners and ignores transparency, so: solid white, mark at ~70%.
writeFileSync(`${root}public/apple-touch-icon.png`, await png(180, 128, '#ffffff'));
copyFileSync(source, `${root}public/favicon.svg`);

await browser.close();
console.log('Wrote public/favicon.svg, public/favicon.ico (16, 32, 48) and public/apple-touch-icon.png');
