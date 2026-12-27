/**
 * The reader and the player, loaded when they are opened. The Library and the
 * page of a link show the same two: named in one place, they are built once.
 */
import { lazy } from '@wordpress/element';

export const ReaderView = lazy(() => import('./reader/ReaderView'));
export const ListenView = lazy(() => import('./listen/ListenView'));
