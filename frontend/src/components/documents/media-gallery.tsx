"use client";

import { useMemo } from "react";
import { AlertCircle, Loader2 } from "lucide-react";
import { Skeleton } from "@/components/ui/skeleton";
import { useSignedDocumentUrl } from "@/hooks/use-signed-document-url";
import { EmptyState } from "@/components/shared/empty-state";
import type { MediaAlbum } from "@/types/documents";

function GalleryImage({
  projectId,
  documentId,
  alt,
}: {
  projectId: number;
  documentId: number;
  alt: string;
}) {
  const { url, loading, error, refresh } = useSignedDocumentUrl(
    projectId,
    documentId,
    "preview",
    true
  );

  if (loading) {
    return <Skeleton className="aspect-video w-full" />;
  }

  if (error || !url) {
    return (
      <div className="flex aspect-video flex-col items-center justify-center gap-2 bg-muted p-2 text-center">
        <AlertCircle className="size-5 text-muted-foreground" />
        <button type="button" className="text-xs text-emerald-700 underline" onClick={() => void refresh()}>
          Retry
        </button>
      </div>
    );
  }

  return (
    <img
      src={url}
      alt={alt}
      className="aspect-video w-full object-cover"
      onError={() => void refresh()}
    />
  );
}

export function MediaGallery({
  projectId,
  albums,
}: {
  projectId: number;
  albums: MediaAlbum[];
}) {
  const images = useMemo(
    () =>
      albums.flatMap((album) =>
        (album.items ?? []).map((item) => ({
          ...item,
          albumTitle: album.title,
        }))
      ),
    [albums]
  );

  if (!images.length) {
    return (
      <EmptyState
        title="No media albums yet"
        description="Upload site photos and assign them to albums from the Upload tab."
      />
    );
  }

  return (
    <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
      {images.map((item) => (
        <figure key={item.id} className="overflow-hidden rounded-lg border">
          {item.document_id ? (
            <GalleryImage
              projectId={projectId}
              documentId={item.document_id}
              alt={item.document?.name ?? item.caption ?? "Site photo"}
            />
          ) : (
            <div className="flex aspect-video items-center justify-center bg-muted">
              <Loader2 className="size-5 animate-spin text-muted-foreground" />
            </div>
          )}
          <figcaption className="p-2 text-xs">
            <p className="truncate font-medium">{item.albumTitle}</p>
            {item.caption && <p className="truncate text-muted-foreground">{item.caption}</p>}
          </figcaption>
        </figure>
      ))}
    </div>
  );
}
