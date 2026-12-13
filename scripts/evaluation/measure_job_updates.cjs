const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const web = path.resolve(__dirname, '../../src/web');
const { chromium } = require(require.resolve('playwright', { paths: [web] }));

async function measure() {
  const job = fs.readFileSync(process.argv[2], 'utf8').trim();
  assert.match(job, /^[a-f0-9-]{36}$/);
  const browser = await chromium.launch({ channel: 'msedge', headless: true });
  try {
    const origin = 'http://127.0.0.1:18876';
    const page = await browser.newPage({ baseURL: origin });
    await page.goto('/jobs');
    const status = page.locator('[data-job="' + job + '"] [data-job-status]');
    await status.waitFor();
    await page.waitForTimeout(1000);
    const sender = await browser.newContext({ baseURL: origin });
    await sender.request.get('/api/bootstrap');
    const cookie = (await sender.cookies()).find((value) => value.name === 'XSRF-TOKEN');
    const times = [];
    let paused = (await status.innerText()) === 'Пауза';
    for (let i = 0; i < 6; i++) {
      const command = paused ? 'resume' : 'pause';
      const target = paused ? 'В очереди' : 'Пауза';
      const begin = performance.now();
      const response = await sender.request.post('/api/jobs/' + job + '/' + command, {
        headers: { Accept: 'application/json', 'X-XSRF-TOKEN': decodeURIComponent(cookie.value) },
      });
      assert(response.ok(), 'Command response ' + response.status());
      const apiMs = Math.round(performance.now() - begin);
      await page.waitForFunction(
        ({ id, target }) =>
          document.querySelector('[data-job="' + id + '"] [data-job-status]')?.textContent ===
          target,
        { id: job, target },
        { timeout: 18000 },
      );
      times.push({ apiMs, requestToUiMs: Math.round(performance.now() - begin) });
      paused = !paused;
    }
    console.log(JSON.stringify(times));
    assert(
      times.every((sample) => sample.requestToUiMs <= 1000),
      'Update exceeded one second',
    );
  } finally {
    await browser.close();
  }
}
measure().catch((error) => {
  console.error(error);
  process.exitCode = 1;
});
