"use client";

import type { MediaAlbum } from "@/types/documents";

export function MediaGallery({ albums }: { albums: MediaAlbum[] }) {
  const images = albums.flatMap((a) =>
    (a.items ?? []).map((item) => ({
      ...item,
      albumTitle: a.title,
      albumType: a.album_type,
    }))
  );

  if (!images.length) {
    return <p className="text-sm text-muted-foreground">No media albums yet. Upload site photos to an album.</p>;
  }

  return (
    <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
      {images.map((item) => (
        <figure key={item.id} className="overflow-hidden rounded-lg border">
          <div className="aspect-video bg-muted flex items-center justify-center text-xs text-muted-foreground">
            {item.document?.name ?? `Document #${item.document_id}`}
          </div>
          <figcaption className="p-2 text-xs">
            <p className="font-medium truncate">{item.albumTitle}</p>
            {item.caption && <p className="text-muted-foreground truncate">{item.caption}</p>}
          </figcaption>
        </figure>
      ))}
    </div>
  );
}
