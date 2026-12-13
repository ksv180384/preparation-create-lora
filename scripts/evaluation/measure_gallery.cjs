const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const web = path.resolve(__dirname, '../../src/web');
const { chromium } = require(require.resolve('playwright', { paths: [web] }));

async function measure() {
  const collections = JSON.parse(fs.readFileSync(process.argv[2], 'utf8'));
  assert.equal(collections.length, 10);
  const browser = await chromium.launch({ channel: 'msedge', headless: true });
  try {
    const page = await browser.newPage({
      baseURL: 'http://127.0.0.1:18876',
      viewport: { width: 1440, height: 900 },
    });
    const devtools = await page.context().newCDPSession(page);
    const media = new Set();
    const thumbnails = new Set();
    const responseTasks = [];
    let metadataRows = 0;
    page.on('response', (response) => {
      const url = new URL(response.url());
      if (url.pathname.startsWith('/api/media/')) {
        media.add(url.pathname.split('/').pop());
      } else if (url.pathname.startsWith('/api/collections/') && url.pathname.endsWith('/images')) {
        responseTasks.push(
          response.json().then(({ data, meta }) => {
            assert.equal(meta.total, 500);
            metadataRows += data.length;
            data.forEach((asset) => thumbnails.add(asset.thumbnail_id));
          }),
        );
      }
    });
    async function open(id) {
      await page.goto('/collections/' + id + '/images?sort=name', {
        waitUntil: 'domcontentloaded',
      });
      await page.waitForFunction(() => {
        const image = document.querySelector('.gallery-card img');
        return image?.complete && image.naturalWidth > 0;
      });
      return Math.round(await page.evaluate(() => performance.now()));
    }
    await open(collections[0]);
    const firstPageMs = [];
    const selectMs = [];
    const heapMiB = [];
    let maxCards = 0;
    for (const id of collections) {
      firstPageMs.push(await open(id));
      selectMs.push(
        await page
          .locator('.gallery-card input')
          .first()
          .evaluate(async (box) => {
            const start = performance.now();
            box.click();
            await new Promise((done) => requestAnimationFrame(() => requestAnimationFrame(done)));
            if (!box.checked) throw new Error('Selection was lost');
            return Math.round(performance.now() - start);
          }),
      );
      for (let pages = 0; pages < 12; pages++) {
        const before = await page.locator('.gallery-scroll').evaluate((view) => {
          view.scrollTop = view.scrollHeight;
          return view.scrollHeight;
        });
        maxCards = Math.max(maxCards, await page.locator('article.gallery-card').count());
        await page.waitForFunction((previous) => {
          const view = document.querySelector('.gallery-scroll');
          const names = [...view.querySelectorAll('.asset-link strong')].map(
            (node) => node.textContent,
          );
          return (
            view.scrollHeight > previous || names.some((name) => /(?:499|999)\.png$/.test(name))
          );
        }, before);
        const reached = await page.locator('.asset-link strong').allTextContents();
        if (reached.some((name) => /(?:499|999)\.png$/.test(name))) break;
        assert(pages < 11, 'Last page not reached');
      }
      const heap = await devtools.send('Runtime.getHeapUsage');
      heapMiB.push(Math.round(heap.usedSize / 1048576));
    }
    await Promise.all(responseTasks);
    assert.equal(thumbnails.size, 5000);
    assert(
      [...media].every((id) => thumbnails.has(id)),
      'Gallery fetched an original',
    );
    assert(maxCards < 100);
    assert(Math.max(...heapMiB) < 128);
    console.log(
      JSON.stringify({
        firstPageMs,
        selectMs,
        heapMiB,
        maxCards,
        metadataRows,
        uniqueThumbnails: thumbnails.size,
        mediaRequestsDistinct: media.size,
        originals: 0,
      }),
    );
    assert(Math.max(...firstPageMs) <= 2000, 'First thumbnail exceeds 2 seconds');
    assert(Math.max(...selectMs) <= 100, 'Selection exceeds 100 ms');
  } finally {
    await browser.close();
  }
}
measure().catch((error) => {
  console.error(error);
  process.exitCode = 1;
});
