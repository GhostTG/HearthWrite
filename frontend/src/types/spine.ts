import type { GenreBucket } from "./genre";

/** Compact row for the homepage story spine shelf (index endpoint). */
export type SpineIndexDTO = {
  id: number;
  title: string;
  url: string;
  genre: string;
  genre_slug: string;
  genre_bucket: GenreBucket | string;
  published_at: string;
  published_ts: number;
  readers: number;
};

export type SpineIndexPayload = {
  items: SpineIndexDTO[];
  count: number;
  generated_at: string;
};

export type SpineSort = "published" | "readers" | "genre";

/** Detail panel payload (CardDTO-shaped + publish fields). */
export type SpineDetailDTO = {
  id: number;
  title: string;
  url: string;
  cover: string;
  author: string;
  genre: string;
  genre_slug?: string;
  genre_bucket?: string;
  rating: number;
  readers: number;
  views: number;
  excerpt: string;
  published_at?: string;
  published_ts?: number;
  chapter_url?: string;
};
