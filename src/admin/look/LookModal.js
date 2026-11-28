/**
 * ARkid Catalogue Link — the dialog that edits a viewer's look.
 *
 * Opened from the viewers list, the product edit screen and the Products list.
 * It reads the viewer and the environments from the plugin's routes, shows the
 * form and the preview, and sends only what the person changed.
 *
 * A viewer is shared by every product that shows it, and the dialog says so.
 */

/**
 * External dependencies
 */
import { useEffect, useState } from '@wordpress/element';
import { speak } from '@wordpress/a11y';
import { Button, Modal, Notice, Spinner } from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import { toggleColor } from '../color-saver';
import * as defaultApi from './look-api';
import { describeError } from './look-api';
import { buildChanges, canSave, formOf } from './look-state';
import { LookForm } from './LookForm';
import { LookPreview } from './LookPreview';

/**
 * @param {Object}   props
 * @param {string}   props.embedId The viewer.
 * @param {string}   props.name    Names the viewer in the title.
 * @param {Function} props.onClose `()` The dialog was closed.
 * @param {Function} props.onSaved `(embed)` The viewer was saved; `embed` is what ARkid answered.
 * @param {Object=}  props.api     The requests; the plugin's routes by default.
 */
export function LookModal({
	embedId,
	name,
	onClose,
	onSaved,
	api = defaultApi,
}) {
	const [attempt, setAttempt] = useState(0);
	const [load, setLoad] = useState({ status: 'loading' });
	const [initial, setInitial] = useState(null);
	const [form, setForm] = useState(null);
	const [saving, setSaving] = useState(false);
	const [errors, setErrors] = useState({});
	const [notice, setNotice] = useState(null);
	const [version, setVersion] = useState(0);

	useEffect(() => {
		let cancelled = false;
		setLoad({ status: 'loading' });

		Promise.allSettled([
			api.getViewer(embedId),
			api.getEnvironments(),
		]).then(([viewer, environments]) => {
			if (cancelled) {
				return;
			}
			if (viewer.status !== 'fulfilled') {
				setLoad({
					status: 'failed',
					message: describeError(viewer.reason).message,
				});
				return;
			}

			const start = formOf(viewer.value);
			setInitial(start);
			setForm(start);
			setLoad({
				status: 'ready',
				embed: viewer.value,
				environments:
					environments.status === 'fulfilled' &&
					Array.isArray(environments.value)
						? environments.value
						: [],
				environmentsFailed:
					environments.status !== 'fulfilled' ||
					!Array.isArray(environments.value),
			});
		});

		return () => {
			cancelled = true;
		};
	}, [api, embedId, attempt]);

	const title = name
		? sprintf(
				/* translators: %s: the name of a viewer */
				__('Edit look: %s', 'arkid-catalogue-link'),
				name
			)
		: __('Edit look', 'arkid-catalogue-link');

	const close = () => {
		if (!saving) {
			onClose();
		}
	};

	const toggle = (variantId) => {
		const result = toggleColor(form.colors, variantId);
		if (!result.colors) {
			if (result.reason === 'last') {
				const message = __(
					'A viewer has to show at least one colour.',
					'arkid-catalogue-link'
				);
				setErrors((current) => ({ ...current, variants: message }));
				speak(message, 'assertive');
			}
			return;
		}

		setForm((current) => ({ ...current, colors: result.colors }));
		setErrors((current) => {
			const next = { ...current };
			delete next.variants;
			return next;
		});
		setNotice(null);
	};

	const change = (changes) => {
		setForm((current) => ({ ...current, ...changes }));
		setErrors({});
		setNotice(null);
	};

	const save = async () => {
		const { embed } = load;
		if (saving || !canSave(initial, form, embed)) {
			return;
		}
		const changes = buildChanges(initial, form, embed);

		setSaving(true);
		setErrors({});
		setNotice(null);
		try {
			const saved = await api.saveViewer(embedId, changes);
			const start = formOf(saved);
			setLoad((current) => ({ ...current, embed: saved }));
			setInitial(start);
			setForm(start);
			setVersion((current) => current + 1);
			setNotice({
				status: 'success',
				message: __('Saved.', 'arkid-catalogue-link'),
			});
			onSaved(saved);
		} catch (error) {
			const said = describeError(error);
			setErrors(said.errors);
			setNotice({
				status: 'error',
				message:
					said.message ||
					__(
						'The changes could not be saved.',
						'arkid-catalogue-link'
					),
			});
		} finally {
			setSaving(false);
		}
	};

	let body;
	if (load.status === 'loading') {
		body = (
			<p className="arkid-catalogue-link__look-loading" role="status">
				<Spinner />
				{__('Loading the viewer…', 'arkid-catalogue-link')}
			</p>
		);
	} else if (load.status === 'failed') {
		body = (
			<>
				<Notice status="error" isDismissible={false}>
					{load.message ||
						__(
							'The viewer could not be loaded.',
							'arkid-catalogue-link'
						)}
				</Notice>
				<p>
					<Button
						variant="secondary"
						onClick={() => setAttempt((current) => current + 1)}
					>
						{__('Try again', 'arkid-catalogue-link')}
					</Button>
				</p>
			</>
		);
	} else {
		const { embed, environments, environmentsFailed } = load;
		body = (
			<div className="arkid-catalogue-link__look">
				<div className="arkid-catalogue-link__look-form">
					{embed.can_edit ? null : (
						<Notice status="info" isDismissible={false}>
							{__(
								'ARkid does not let this API key change this viewer. You can still link it to products.',
								'arkid-catalogue-link'
							)}
						</Notice>
					)}
					{notice ? (
						<Notice
							status={notice.status}
							onRemove={() => setNotice(null)}
						>
							{notice.message}
						</Notice>
					) : null}
					<p className="description">
						{__(
							'A viewer can be shown on several products. A change applies to all of them.',
							'arkid-catalogue-link'
						)}
					</p>
					<LookForm
						form={form}
						initial={initial}
						embed={embed}
						environments={environments}
						environmentsFailed={environmentsFailed}
						errors={errors}
						disabled={!embed.can_edit || saving}
						onToggleColor={toggle}
						onChange={change}
					/>
					<div className="arkid-catalogue-link__look-actions">
						<Button
							variant="primary"
							onClick={save}
							isBusy={saving}
							disabled={saving || !canSave(initial, form, embed)}
							accessibleWhenDisabled
						>
							{saving
								? __('Saving…', 'arkid-catalogue-link')
								: __('Save changes', 'arkid-catalogue-link')}
						</Button>
						<Button variant="tertiary" onClick={close}>
							{__('Close', 'arkid-catalogue-link')}
						</Button>
					</div>
				</div>
				<LookPreview
					embedUrl={embed.embed_url}
					name={name}
					version={version}
				/>
			</div>
		);
	}

	return (
		<Modal
			title={title}
			onRequestClose={close}
			className="arkid-catalogue-link__look-modal"
			size="large"
			shouldCloseOnClickOutside={false}
		>
			{body}
		</Modal>
	);
}
