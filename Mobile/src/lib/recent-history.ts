import AsyncStorage from '@react-native-async-storage/async-storage';

import { deleteRecentHistory, getRecentHistory, recordRecentVisit, type RecentHistoryCard, type Song } from './api';

const RECENT_SONGS_KEY = 'melodify_mobile_recent_songs';
const RECENT_ENTITIES_KEY = 'melodify_mobile_recent_entities';
const MAX_RECENT_SONGS = 40;
const MAX_RECENT_ENTITIES = 60;

export type RecentEntityKind = 'playlist' | 'album' | 'artist';
export type RecentEntity = {
  kind: RecentEntityKind;
  id: string;
  slug: string | null;
  name: string;
  image: string | null;
  subtitle?: string | null;
};

export type RecentSong = Pick<
  Song,
  | 'id'
  | 'title'
  | 'slug'
  | 'duration_seconds'
  | 'artist'
  | 'artists'
  | 'publisher'
  | 'album'
  | 'preview_url'
  | 'is_hot'
  | 'preview_limit_seconds'
  | 'cover_url'
  | 'audio_url'
  | 'stream_url'
  | 'source_url'
  | 'is_favorite'
>;

// The server keeps the history of an account or visitor; this device keeps a copy so the screens open at once and
// items the server cannot hold (songs from outside the catalog) are not lost. Server ids are MongoDB ids.
const SERVER_ID = /^[a-f0-9]{24}$/i;
const lastReported = new Map<string, number>();
const REPORT_EVERY_MS = 30_000;

function reportToServer(category: RecentHistoryCard['category'], id: string) {
  if (!SERVER_ID.test(id)) return;
  const key = category + ':' + id;
  const now = Date.now();
  if (now - (lastReported.get(key) ?? 0) < REPORT_EVERY_MS) return;
  lastReported.set(key, now);
  void recordRecentVisit(category, id).catch(() => lastReported.delete(key));
}

/**
 * Replaces the local copy with the server's history (the account's, or this visitor's), keeping the items the server
 * cannot hold. Called when a screen that shows the history opens.
 */
export async function syncRecentFromServer(): Promise<void> {
  const { data } = await getRecentHistory();
  const songs: RecentSong[] = data
    .filter((card) => card.category === 'song')
    .map((card) => ({
      id: card.id,
      title: card.title,
      slug: card.slug,
      duration_seconds: card.duration_seconds ?? null,
      artist: { id: null, name: card.subtitle },
      artists: [],
      publisher: card.publisher ?? null,
      preview_url: null,
      cover_url: card.image_url,
    }));
  const entities: RecentEntity[] = data
    .filter((card): card is RecentHistoryCard & { category: RecentEntityKind } => card.category === 'playlist' || card.category === 'album' || card.category === 'artist')
    .map((card) => ({ kind: card.category, id: card.id, slug: card.slug, name: card.title, image: card.image_url, subtitle: card.subtitle }));

  const [localSongs, localEntities] = await Promise.all([getRecentSongs(), getRecentEntities()]);
  const keptSongs = localSongs.filter((song) => !SERVER_ID.test(song.id));
  const keptEntities = localEntities.filter((entity) => !SERVER_ID.test(entity.id));
  await Promise.all([
    AsyncStorage.setItem(RECENT_SONGS_KEY, JSON.stringify([...songs, ...keptSongs].slice(0, MAX_RECENT_SONGS))),
    AsyncStorage.setItem(RECENT_ENTITIES_KEY, JSON.stringify([...entities, ...keptEntities].slice(0, MAX_RECENT_ENTITIES))),
  ]);
}

/** Removes items of one category from this device and, for catalog items, from the server. */
export async function removeRecentItems(category: 'song' | RecentEntityKind, ids: string[]): Promise<void> {
  if (!ids.length) return;
  const serverIds = ids.filter((id) => SERVER_ID.test(id));
  if (serverIds.length) await deleteRecentHistory(category, serverIds);
  const removed = new Set(ids);
  if (category === 'song') {
    const songs = await getRecentSongs();
    await AsyncStorage.setItem(RECENT_SONGS_KEY, JSON.stringify(songs.filter((song) => !removed.has(song.id))));
  } else {
    const entities = await getRecentEntities();
    await AsyncStorage.setItem(RECENT_ENTITIES_KEY, JSON.stringify(entities.filter((entity) => entity.kind !== category || !removed.has(entity.id))));
  }
  // Opening one of them again must be reported again.
  ids.forEach((id) => lastReported.delete(category + ':' + id));
}

export async function getRecentSongs(): Promise<RecentSong[]> {
  const stored = await AsyncStorage.getItem(RECENT_SONGS_KEY);
  if (!stored) {
    return [];
  }
  try {
    const parsed = JSON.parse(stored) as RecentSong[];
    return Array.isArray(parsed) ? parsed.slice(0, MAX_RECENT_SONGS) : [];
  } catch {
    return [];
  }
}

export async function recordRecentSong(song: Song): Promise<void> {
  const current = await getRecentSongs();
  const compactSong: RecentSong = {
    id: song.id,
    title: song.title,
    slug: song.slug,
    duration_seconds: song.duration_seconds,
    artist: song.artist,
    artists: song.artists,
    publisher: song.publisher,
    album: song.album,
    preview_url: song.preview_url,
    is_hot: song.is_hot,
    preview_limit_seconds: song.preview_limit_seconds,
    cover_url: song.cover_url,
    audio_url: song.audio_url,
    stream_url: song.stream_url,
    source_url: song.source_url,
    is_favorite: song.is_favorite,
  };
  const next = [compactSong, ...current.filter((item) => item.id !== song.id)].slice(0, MAX_RECENT_SONGS);
  await AsyncStorage.setItem(RECENT_SONGS_KEY, JSON.stringify(next));
  reportToServer('song', song.id);
}

export async function clearRecentSongs(): Promise<void> {
  await AsyncStorage.removeItem(RECENT_SONGS_KEY);
}

export async function getRecentEntities(): Promise<RecentEntity[]> {
  const stored = await AsyncStorage.getItem(RECENT_ENTITIES_KEY);
  if (!stored) return [];
  try {
    const parsed = JSON.parse(stored) as RecentEntity[];
    return Array.isArray(parsed) ? parsed.slice(0, MAX_RECENT_ENTITIES) : [];
  } catch {
    return [];
  }
}

export async function recordRecentEntity(entity: RecentEntity): Promise<void> {
  const current = await getRecentEntities();
  const next = [entity, ...current.filter((item) => item.kind !== entity.kind || item.id !== entity.id)]
    .slice(0, MAX_RECENT_ENTITIES);
  await AsyncStorage.setItem(RECENT_ENTITIES_KEY, JSON.stringify(next));
  reportToServer(entity.kind, entity.id);
}
