'use client';

import Link from 'next/link';
import { useEffect, useState } from 'react';

import { ArtistNames } from '@/components/artists';
import { PlayGlyph } from '@/components/icons/PlayGlyph';
import { usePlayerControls } from '@/components/player';
import { SongRowActionMenu } from '@/components/songs/SongRowActionMenu';
import { ApiError, getSharedFavorites, type Song } from '@/lib/api';
import { songPath } from '@/lib/recent-history';

type Shared = { owner: { name: string; avatar_url: string | null }; songs: Song[] };

function formatDuration(seconds: number | null | undefined) {
  if (seconds === null || seconds === undefined) return '--:--';
  return `${String(Math.floor(seconds / 60)).padStart(2, '0')}:${String(seconds % 60).padStart(2, '0')}`;
}

export default function SharedFavoritesPage({ token }: { token: string }) {
  const { playSong, track } = usePlayerControls();
  const [result, setResult] = useState<{ token: string; shared: Shared | null; error: string }>({ token: '', shared: null, error: '' });

  useEffect(() => {
    let cancelled = false;
    getSharedFavorites(token)
      .then(({ data }) => {
        if (!cancelled) setResult({ token, shared: data, error: '' });
      })
      .catch((cause: unknown) => {
        if (!cancelled) setResult({ token, shared: null, error: cause instanceof ApiError && cause.status === 404 ? 'Liên kết chia sẻ không còn tồn tại.' : 'Không thể tải danh sách lúc này.' });
      });
    return () => { cancelled = true; };
  }, [token]);

  const loading = result.token !== token;
  const shared = loading ? null : result.shared;

  return (
    <main className="min-h-[calc(100vh-80px)] bg-[#202a28] px-5 pb-12 pt-8 text-white sm:px-8">
      {loading ? <p role="status" className="text-white/60">Đang tải…</p> : null}
      {!loading && result.error ? <p role="alert" className="rounded-lg bg-white/[0.06] px-4 py-5 text-sm text-white/70">{result.error}</p> : null}
      {shared ? (
        <>
          <h1 className="text-[30px] font-extrabold tracking-[-0.04em]">Yêu thích của {shared.owner.name}</h1>
          <p className="mt-1 text-sm text-white/55">{shared.songs.length} bài hát</p>
          <button type="button" disabled={shared.songs.length === 0} onClick={() => playSong(shared.songs[0], shared.songs)} className="mt-5 inline-flex h-11 items-center gap-2 rounded-full bg-[#08c6d9] px-6 text-sm font-bold text-[#07363a] hover:bg-[#22d7e7] disabled:opacity-50">
            <PlayGlyph className="size-4" />
            Phát tất cả
          </button>
          {shared.songs.length === 0 ? <p className="mt-6 text-sm text-white/60">Danh sách này chưa có bài hát nào.</p> : null}
          <ol className="mt-6 space-y-0.5">
            {shared.songs.map((song, index) => (
              <li key={song.id} className="group grid grid-cols-[32px_minmax(0,1fr)_64px_32px] items-center gap-3 rounded-lg px-2 py-2.5 hover:bg-white/[0.04] sm:grid-cols-[40px_minmax(0,1fr)_minmax(160px,0.8fr)_64px_32px]">
                <span className="text-[13px] text-white/60">{index + 1}</span>
                <div className="flex min-w-0 items-center gap-3">
                  <button type="button" aria-label={`Phát ${song.title}`} onClick={() => playSong(song, shared.songs)} className="relative size-11 shrink-0 overflow-hidden rounded-[4px] bg-black/20 bg-cover bg-center" style={{ backgroundImage: `url("${song.cover_url || '/images/cover-placeholder.svg'}")` }}>
                    <span className="absolute inset-0 grid place-items-center bg-black/45 opacity-0 group-hover:opacity-100"><PlayGlyph className="size-4" /></span>
                  </button>
                  <Link href={songPath(song)} className={`truncate text-sm font-bold hover:text-cyan-300 ${track?.id === song.id ? 'text-cyan-300' : 'text-white'}`}>{song.title}</Link>
                </div>
                <ArtistNames artists={song.artists?.length ? song.artists : song.artist ? [song.artist] : []} className="hidden truncate text-[13px] text-white/65 sm:block" />
                <span className="text-right text-xs text-white/60">{formatDuration(song.duration_seconds)}</span>
                <SongRowActionMenu song={song} />
              </li>
            ))}
          </ol>
        </>
      ) : null}
    </main>
  );
}
