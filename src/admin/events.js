/**
 * ARkid Catalogue Link — the events the admin scripts send each other.
 *
 * The clickable colour dots (`dots-editor.js`, in the main admin script) and the
 * dialog that edits a viewer's look (`look/`, a script of its own) share a
 * viewer. They know nothing of each other but these two names.
 */

/** Sent on `document` by whoever is about to read a viewer: its detail's `pending` list takes the promises to wait for. */
export const FLUSH_EVENT = 'arkid-catalogue-link:flush';

/** Sent on `document` once a viewer was saved elsewhere: its detail's `embed` is what the route answered. */
export const SAVED_EVENT = 'arkid-catalogue-link:embed-saved';
