import type { Metadata } from 'next';

import SharedFavoritesPage from '@/components/favorites/SharedFavoritesPage';

// The address is a private share link: search engines must not list it.
export const metadata: Metadata = {
  title: 'Danh sách yêu thích được chia sẻ - Melodify',
  robots: { index: false, follow: false },
};

export default async function SharedFavoritesRoute({ params }: { params: Promise<{ token: string }> }) {
  const { token } = await params;
  return <SharedFavoritesPage key={token} token={token} />;
}
