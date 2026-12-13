import type { LocationQuery } from 'vue-router';
export function savedQuery(collection: string): LocationQuery {
  try {
    return JSON.parse(sessionStorage.getItem('gallery-query:' + collection) ?? '{}');
  } catch {
    return {};
  }
}
export function rememberQuery(collection: string, query: LocationQuery) {
  sessionStorage.setItem('gallery-query:' + collection, JSON.stringify(query));
}
export function savedScrollTop(collection: string, filters: object, gridOffset: number) {
  const page = sessionStorage.getItem(scrollKey(collection, filters));
  if (page !== null) {
    return Number(page) || 0;
  }
  const old = Number(
    sessionStorage.getItem('gallery-scroll:' + collection + ':' + JSON.stringify(filters)),
  );
  return old > 0 ? gridOffset + old : 0;
}
export function scrollKey(collection: string, filters: object) {
  return 'gallery-page-scroll:' + collection + ':' + JSON.stringify(filters);
}
