export type CollectionQuality = {
  assets: number;
  resolutions: Record<string, number>;
  coverage: Record<string, number>;
  people: Record<string, number>;
  exact_pairs: number;
  similar_pairs: number;
  quality_checked_assets: number;
  generated_assets: number;
  pending_generation_reviews: number;
  pending_outpaints: { asset: string; name: string; draft: string; item: string }[];
  people_to_review: { asset: string; name: string }[];
};

export const coverageFields: Record<string, string> = {
  framing: 'План',
  angle: 'Ракурс',
  pose: 'Поза',
  outfit: 'Одежда',
  background: 'Фон и свет',
};
