/**
 * ARkid Catalogue Link — the events the admin scripts send each other.
 *
 * The clickable colour dots (`dots-editor.js`, in the main admin script) and the
 * dialogs that edit a viewer's look and create a viewer (`look/` and `create/`,
 * a script of their own) share viewers and products with the main admin script.
 * They know nothing of each other but these names.
 */

/** Sent on `document` by whoever is about to read a viewer: its detail's `pending` list takes the promises to wait for. */
export const FLUSH_EVENT = 'arkid-catalogue-link:flush';

/** Sent on `document` once a viewer was saved elsewhere: its detail's `embed` is what the route answered. */
export const SAVED_EVENT = 'arkid-catalogue-link:embed-saved';

/** Sent on `document` by whoever offers "Create new viewer" without a button of its own to click: its detail says for which product (`productId`, `name`, `mode`) and where focus goes back to (`trigger`). */
export const CREATE_EVENT = 'arkid-catalogue-link:create-viewer';

/** Sent on `document` once the dialog made a viewer and linked it to a product of the Products list: its detail is `productId`, `name` and `data`, what the link route answered. */
export const LINKED_EVENT = 'arkid-catalogue-link:embed-linked';

/** Sent on `document` once the dialog made a viewer for the product edit screen's picker to choose: its detail is `productId`, `embed` and `label`. */
export const CREATED_EVENT = 'arkid-catalogue-link:embed-created';
