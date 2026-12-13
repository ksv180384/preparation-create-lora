import { begin, inspect, sendFile, type Manifest } from './importFiles';

export function sceneCopy(collection: string, file: File) {
  const entry = {
    upload_key: crypto.randomUUID(),
    relative_path: file.name,
    bytes: file.size,
    status: 'pending',
  };
  const manifest: Manifest = { key: crypto.randomUUID(), entries: [entry] };
  return async function save() {
    manifest.id ??= await begin(collection, manifest);
    const id = manifest.id;
    let [row] = await inspect(id);
    if (row.status === 'pending' || row.status === 'failed') {
      await sendFile(id, row, file, () => {});
      [row] = await inspect(id);
    }
    const deadline = Date.now() + 120000;
    while (row.status === 'checking' && Date.now() < deadline) {
      await new Promise((resolve) => setTimeout(resolve, 750));
      [row] = await inspect(id);
    }
    if (row.status === 'checking') {
      throw new Error(
        'Коллекция ещё проверяет файл. Повторите сохранение, чтобы узнать результат.',
      );
    }
    if (row.status !== 'ready' || !row.asset_id) {
      throw new Error(row.message || 'Не удалось сохранить копию в коллекции.');
    }
    return row.asset_id;
  };
}
