<?php
namespace SulayrWebp;

/**
 * What happened to one image file.
 */
enum Result: string {
    case Created     = 'created';
    // The WebP was not smaller than the original, so it was discarded.
    case Larger      = 'larger';
    // Already handled, and the original has not changed since.
    case Current     = 'current';
    // There is a WebP made by something else (Imagify): never touched.
    case Foreign     = 'foreign';
    case Unsupported = 'unsupported';
    case Failed      = 'failed';
}
