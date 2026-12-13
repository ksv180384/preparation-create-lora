import assert from 'node:assert/strict';
import { createHash } from 'node:crypto';
import { readFile } from 'node:fs/promises';
import { chromium } from 'playwright';
import { unzipSync } from 'fflate';

const baseURL = process.env.STUDIO_URL;
assert(
  baseURL && process.env.STUDIO_FIXTURES,
  'Set STUDIO_URL and STUDIO_FIXTURES for the disposable test studio',
);
const input = JSON.parse(
  (await readFile(process.env.STUDIO_FIXTURES, 'utf8')).replace(/^\uFEFF/, ''),
);
const files = input.map(({ name, mimeType, bytes }) => ({
  name,
  mimeType,
  buffer: Buffer.from(bytes, 'base64'),
}));
assert.equal(files.length, 24);
const hash = (bytes) => createHash('sha256').update(bytes).digest('hex');
const browser = await chromium.launch({
  channel: process.env.PLAYWRIGHT_CHANNEL || undefined,
  headless: true,
});
try {
  const page = await browser.newPage({ baseURL, viewport: { width: 1280, height: 940 } });
  page.setDefaultTimeout(45000);
  await page.goto('/library/collections');
  const name = 'Manual E2E ' + Date.now();
  await page.getByRole('button', { name: 'Создать коллекцию', exact: true }).click();
  const createDialog = page.getByRole('dialog', { name: 'Новая коллекция' });
  await createDialog.getByLabel('Название коллекции').fill(name);
  const created = page.waitForResponse(
    (r) => r.request().method() === 'POST' && r.url().endsWith('/api/collections'),
  );
  await createDialog.getByRole('button', { name: 'Создать коллекцию' }).click();
  const collection = (await (await created).json()).data.id;
  await page.goto('/collections/' + collection + '/import');
  await page.locator('input[type=file]').first().setInputFiles(files);
  await page.getByRole('button', { name: 'Импортировать', exact: true }).click();
  await page.waitForFunction(
    () =>
      [...document.querySelectorAll('.import-list li')].filter((e) =>
        e.textContent.includes('Готово'),
      ).length === 24,
    null,
    { timeout: 150000 },
  );
  console.log('Imported 24 images');
  const request = async (path, method = 'GET', data) =>
    page.evaluate(
      async ({ path, method, data }) => {
        const token = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/)[1];
        const response = await fetch('/api/' + path, {
          method,
          headers: {
            'Content-Type': 'application/json',
            'X-XSRF-TOKEN': decodeURIComponent(token),
            Accept: 'application/json',
          },
          body: JSON.stringify(data),
        });
        const result = await response.json();
        if (!response.ok) {
          throw Error(JSON.stringify(result));
        }
        return result.data;
      },
      { path, method, data },
    );
  await page.waitForFunction(
    async (id) => {
      const r = await fetch('/api/collections/' + id + '/images');
      const j = await r.json();
      return j.data.length === 24 && j.data.every((x) => x.normalized_id);
    },
    collection,
    { timeout: 150000, polling: 700 },
  );
  const images = await request('collections/' + collection + '/images');
  assert.equal(images.length, 24);
  for (const asset of images) {
    await request('images/' + asset.id + '/caption', 'PATCH', {
      expected_version: asset.version,
      text: 'Colored rectangle in ' + asset.original_name,
    });
  }
  await page.goto('/collections/' + collection + '/images');
  await page.locator('[data-asset]').first().waitFor();
  await page.waitForFunction(
    async () => {
      const cards = [...document.querySelectorAll('[data-asset] input[type=checkbox]')];
      for (const box of cards) {
        if (!box.checked) {
          box.click();
          await new Promise((resolve) => setTimeout(resolve, 0));
        }
      }
      const view = document.querySelector('.main-scroll');
      view.scrollTop += 300;
      return (
        JSON.parse(
          sessionStorage.getItem('selected-images:' + location.pathname.split('/')[2]) || '[]',
        ).length === 24
      );
    },
    null,
    { polling: 100 },
  );
  console.log('Selected 24 reviewed images');
  await page.getByRole('button', { name: /Создать набор/ }).click();
  const composer = page.getByRole('dialog', { name: 'Новый набор' });
  await composer.getByLabel('Название набора').fill(name);
  const lastFrame = composer.locator('article').last();
  await lastFrame.getByRole('button', { name: 'Увеличить кадр' }).click();
  await lastFrame.getByRole('button', { name: 'Свернуть изображение' }).click();
  await composer.getByRole('button', { name: 'Создать набор', exact: true }).click();
  await page.getByRole('button', { name: 'Редактировать кадр' }).first().click();
  const editor = page.getByRole('dialog');
  await editor.getByRole('tab', { name: 'Описание', selected: true }).waitFor();
  await editor.getByRole('tab', { name: 'Кадрирование' }).click();
  await page.getByLabel('Ширина (0–1)').fill('0.5');
  await page.getByLabel('Максимальная сторона').fill('64');
  await editor.getByRole('button', { name: 'Сохранить обрезку' }).click();
  await page.waitForFunction(
    () => document.querySelector('img[alt="Подготовленный кадр"]')?.naturalWidth > 0,
  );
  await editor.getByRole('tab', { name: 'Описание', exact: true }).click();
  await editor.getByLabel('Подпись итогового кадра').fill('Cropped rectangle, confirmed');
  await editor.getByRole('tab', { name: 'Кадрирование' }).click();
  await editor.getByRole('tab', { name: 'Описание', exact: true }).click();
  assert.equal(
    await editor.getByLabel('Подпись итогового кадра').inputValue(),
    'Cropped rectangle, confirmed',
  );
  const caption = page.waitForResponse(
    (r) => r.request().method() === 'PATCH' && r.url().endsWith('/caption'),
  );
  await editor.getByRole('button', { name: 'Следующий кадр' }).click();
  assert((await caption).ok());
  await editor.getByText('Кадр 2 из 24', { exact: true }).waitFor();
  await editor.getByRole('button', { name: 'Предыдущий кадр' }).click();
  await editor.getByText('Кадр 1 из 24', { exact: true }).waitFor();
  await editor.getByText('Описание сохранено', { exact: true }).waitFor();
  assert.equal(
    await editor.getByLabel('Подпись итогового кадра').inputValue(),
    'Cropped rectangle, confirmed',
  );
  await editor.getByRole('button', { name: 'Закрыть редактор' }).click();
  await page.getByRole('button', { name: 'Публикация и экспорт' }).click();
  await page.getByRole('button', { name: 'Проверить набор' }).click();
  await page.getByText('Набор готов к публикации').waitFor();
  await page.getByLabel('Я сверю параметры с настройками тренера перед обучением.').check();
  const dl = page.waitForEvent('download');
  await page.getByRole('button', { name: 'Опубликовать и скачать ZIP' }).click();
  const zip = unzipSync(await readFile(await (await dl).path()));
  const manifest = JSON.parse(new TextDecoder().decode(zip['manifest.json']));
  assert.equal(manifest.items.length, 24);
  assert.equal(Object.keys(zip).length, 50);
  for (const row of manifest.items) {
    const original = files.find((f) => f.name === row.original_name);
    assert.equal(hash(original.buffer), row.original_sha256);
    const media = await page.request.get('/api/media/' + row.asset_id);
    assert(media.ok());
    assert.equal(hash(await media.body()), row.original_sha256);
    assert.equal(hash(zip[row.export_basename + '.png']), row.sha256);
    assert.equal(hash(zip[row.export_basename + '.txt']), row.caption_sha256);
  }
  assert(
    manifest.items.some(
      (row) => row.transform?.max_edge === 64 && row.caption === 'Cropped rectangle, confirmed',
    ),
  );
  console.log(
    '24 originals unchanged, 24 image/TXT pairs verified; revision ' + manifest.revision_id,
  );
} finally {
  await browser.close();
}
