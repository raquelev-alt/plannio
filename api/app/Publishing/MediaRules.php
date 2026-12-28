<?php

namespace App\Publishing;

/** Lo que cada red exige a los archivos de una publicación, según su documentación oficial. Se revisa antes de programar. */
final class MediaRules
{
    /** @param list<object{kind:string,size_bytes:int|string,duration:?float}> $media */
    public static function problem(string $platform, string $format, array $media, string $text): ?string
    {
        $videos = array_values(array_filter($media, fn ($m) => $m->kind === 'video'));
        $photos = count($media) - count($videos);
        $n = count($media);
        $seconds = $videos[0]->duration ?? null;

        return match ($platform) {
            'instagram' => match (true) {
                $n === 0 => 'necesita al menos una foto o un video.',
                $n > 10 => 'admite hasta 10 archivos por carrusel.',
                $format === 'carousel' && $n < 2 => 'un carrusel necesita al menos 2 archivos.',
                $format === 'reel' && ($n !== 1 || $videos === []) => 'un reel necesita un solo video.',
                $format === 'story' && $n !== 1 => 'una historia lleva una sola foto o video.',
                $format === 'story' && $seconds > 60 => 'el video de una historia dura 60 segundos como máximo.',
                $seconds !== null && ($seconds < 3 || $seconds > 900) => 'el video debe durar entre 3 segundos y 15 minutos.',
                default => null,
            },
            'facebook' => match (true) {
                $n === 0 && trim($text) === '' => 'escribe un texto o agrega un archivo.',
                $format === 'carousel' && $n < 2 => 'un carrusel necesita al menos 2 fotos.',
                $format === 'reel' && ($n !== 1 || $videos === []) => 'un reel necesita un solo video.',
                $format === 'reel' && $seconds !== null && ($seconds < 3 || $seconds > 90) => 'un reel dura entre 3 y 90 segundos.',
                $format === 'story' && $n !== 1 => 'una historia lleva una sola foto o video.',
                $videos !== [] && $n > 1 => 'no mezcla un video con otros archivos en la misma publicación.',
                default => null,
            },
            'tiktok' => match (true) {
                $n === 0 => 'necesita un video o al menos una foto.',
                $videos !== [] && $n > 1 => 'publica un solo video, sin otros archivos.',
                $photos > 35 => 'admite hasta 35 fotos.',
                default => null,
            },
            'youtube' => match (true) {
                count($videos) !== 1 || $n !== 1 => 'necesita un solo video.',
                $format === 'yt_short' && $seconds > 180 => 'un Short dura 3 minutos como máximo.',
                default => null,
            },
            'linkedin' => match (true) {
                $format === 'li_carousel' => 'el carrusel de documento necesita un PDF, que Plannio todavía no admite. Elige «Publicación» y agrega varias fotos.',
                $n === 0 && trim($text) === '' => 'escribe un texto o agrega un archivo.',
                $videos !== [] && $n > 1 => 'no mezcla un video con otros archivos en la misma publicación.',
                $n > 20 => 'admite hasta 20 fotos.',
                default => null,
            },
            'google_business' => match (true) {
                $format !== 'gbp_update' => 'las ofertas y los eventos necesitan fechas de inicio y fin que Plannio todavía no pide. Elige «Novedad».',
                $videos !== [] => 'solo admite fotos.',
                trim($text) === '' => 'escribe el texto de la novedad.',
                default => null,
            },
            default => null,
        };
    }
}
