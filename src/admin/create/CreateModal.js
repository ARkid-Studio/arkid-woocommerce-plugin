/**
 * ARkid Catalogue Link — the dialog that creates a viewer from the ARkid
 * catalogue.
 *
 * Opened from the viewer list and the Overview (a viewer for no product in
 * particular), from the Products list's "Link viewer" dialog (a viewer that is
 * linked to that product at once) and from the product edit screen (a viewer that
 * the picker chooses, and that is linked when the product is saved).
 *
 * The person chooses a type, a brand and a model, sets the look as in "Edit
 * look", and confirms. The confirmation says what creating costs: a viewer can
 * count against the ARkid plan. Creating and linking are two requests. A viewer
 * that was made and could not be linked is remembered for the product
 * (`created-memory.js`), and what the dialog offers then is to link it, never to
 * create another.
 *
 * What ARkid says about an error (a plan with no room, a refused colour) is shown
 * as the text it is, through React, never as markup.
 */

/**
 * External dependencies
 */
import { useEffect, useRef, useState } from '@wordpress/element';
import {
	Button,
	Modal,
	Notice,
	SelectControl,
	Spinner,
} from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import { enabledVariants, toggleColor } from '../color-saver';
import {
	forgetCreated,
	recallCreated,
	rememberCreated,
} from '../created-memory';
import { LookForm } from '../look/LookForm';
import * as defaultApi from './create-api';
import { describeError, isAnswerLost } from './create-api';
import {
	NO_BRAND,
	brandKey,
	brandsOf,
	buildBody,
	canCreate,
	chooseType,
	lookOf,
	modelName,
	productsOf,
	startChoice,
	typeCounts,
} from './create-state';
import { CreatePreview } from './CreatePreview';
import { TypeChoice, typeWords } from './TypeChoice';

/** How many suggestions are offered as buttons above the choice. */
const SUGGESTIONS = 3;

/**
 * The name of a viewer ARkid made or has: "Brand Model".
 *
 * @param {Object} embed The viewer.
 * @return {string} The name.
 */
function viewerName(embed) {
	return modelName(embed?.brand_name, embed?.product_name);
}

/**
 * The name of an environment in the list ARkid offers, or its id.
 *
 * @param {Array}  environments The list.
 * @param {string} id           The environment.
 * @return {string} The name.
 */
function environmentName(environments, id) {
	return environments.find((item) => item.environment === id)?.name || id;
}

/**
 * What the button that links a viewer that exists says.
 *
 * @param {string} busy 'linking' while the request is out.
 * @param {string} mode The mode of the dialog.
 * @return {string} The label.
 */
function linkLabel(busy, mode) {
	if (busy === 'linking') {
		return __('Linking…', 'arkid-catalogue-link');
	}

	return mode === 'metabox'
		? __('Use this viewer', 'arkid-catalogue-link')
		: __('Link viewer', 'arkid-catalogue-link');
}

/**
 * What the button that creates the viewer says.
 *
 * @param {string} busy 'creating' or 'linking' while a request is out.
 * @return {string} The label.
 */
function createLabel(busy) {
	if (busy === 'linking') {
		return __('Linking…', 'arkid-catalogue-link');
	}

	return busy === 'creating'
		? __('Creating…', 'arkid-catalogue-link')
		: __('Create viewer', 'arkid-catalogue-link');
}

/**
 * Where the viewer goes, said before it is made.
 *
 * @param {string} mode     The mode of the dialog.
 * @param {string} shopName The product's name, '' for none.
 * @return {string} The sentence.
 */
function destination(mode, shopName) {
	if (shopName && mode === 'list') {
		return sprintf(
			/* translators: %s: the name of a product of the shop */
			__('It is linked to “%s” at once.', 'arkid-catalogue-link'),
			shopName
		);
	}
	if (shopName && mode === 'metabox') {
		return sprintf(
			/* translators: %s: the name of a product of the shop */
			__(
				'It is chosen for “%s” and linked when you update the product.',
				'arkid-catalogue-link'
			),
			shopName
		);
	}

	return __('It is not linked to a product.', 'arkid-catalogue-link');
}

/**
 * Where the viewer went, said once it was made without a link.
 *
 * @param {string} mode The mode of the dialog.
 * @return {string} The sentence.
 */
function whereItWent(mode) {
	return mode === 'metabox'
		? __(
				'It is chosen for this product. It is linked when you update the product.',
				'arkid-catalogue-link'
			)
		: __(
				'It is not linked to a product yet. Link it from a product’s page or from the Products list.',
				'arkid-catalogue-link'
			);
}

/**
 * @param {Object}      props
 * @param {Object|null} props.product   The shop product the viewer is for, `{id, name}`, or null for none.
 * @param {string}      props.mode      'none' (a viewer for no product), 'list' (link it to the product at once) or 'metabox' (the product edit screen chooses it).
 * @param {Function}    props.onClose   `()` The dialog was closed.
 * @param {Function}    props.onCreated `({embed, label})` A viewer was made.
 * @param {Function}    props.onLinked  `(data)` The viewer was linked to the product; `data` is what the link route answered.
 * @param {Object=}     props.api       The requests; the plugin's routes by default.
 */
export function CreateModal({
	product,
	mode = 'none',
	onClose,
	onCreated,
	onLinked,
	api = defaultApi,
}) {
	const productId = product?.id || 0;
	const shopName = product?.name || '';
	const withProduct = productId > 0 && mode !== 'none';

	// 'recovering': a viewer made for this product earlier is looked up.
	// 'unlinked': a viewer that exists and is not linked. 'form' and 'confirm':
	// the two steps of making one. 'created': it was made.
	const [phase, setPhase] = useState(
		withProduct && recallCreated(productId) ? 'recovering' : 'form'
	);
	const [kept, setKept] = useState(null);
	const [made, setMade] = useState(null);
	const [busy, setBusy] = useState('');
	const [catalogue, setCatalogue] = useState({ status: 'loading' });
	const [attempt, setAttempt] = useState(0);
	const [choice, setChoice] = useState({
		type: '',
		brand: '',
		productId: '',
	});
	const [detail, setDetail] = useState({ status: 'idle' });
	const [detailAttempt, setDetailAttempt] = useState(0);
	const [environments, setEnvironments] = useState({
		list: [],
		failed: false,
	});
	const [initial, setInitial] = useState(null);
	const [form, setForm] = useState(null);
	const [errors, setErrors] = useState({});
	const [notice, setNotice] = useState(null);

	const environmentsRef = useRef(null);
	const working = useRef(false);
	const headingRef = useRef(null);
	const firstStep = useRef(true);

	// The step that was reached takes the focus: the button that was pressed is
	// gone, and a dialog whose focus fell to the page is one a keyboard loses.
	const loadingStep =
		phase !== 'recovering' &&
		phase !== 'unlinked' &&
		catalogue.status !== 'ready';
	const step = loadingStep ? 'loading' : phase;
	useEffect(() => {
		if (firstStep.current) {
			firstStep.current = false;
			return;
		}
		headingRef.current?.focus();
	}, [step]);

	// A viewer made earlier for this product and not linked.
	useEffect(() => {
		if (phase !== 'recovering') {
			return undefined;
		}
		let cancelled = false;
		const id = recallCreated(productId);

		api.getViewer(id).then(
			(embed) => {
				if (!cancelled) {
					setKept({
						id,
						label: viewerName(embed) || id,
						name: viewerName(embed) || id,
						embed,
					});
					setPhase('unlinked');
				}
			},
			(error) => {
				if (cancelled) {
					return;
				}
				if (error?.data?.status === 404) {
					// It was deleted: there is nothing to link.
					forgetCreated(productId);
					setPhase('form');
					return;
				}
				// ARkid could not say. The viewer may well be there: offer to link it.
				setKept({ id, label: id, name: id, embed: null });
				setPhase('unlinked');
			}
		);

		return () => {
			cancelled = true;
		};
	}, [phase, productId, api]);

	// The catalogue, once there is a form to show it in.
	const needsCatalogue = phase !== 'recovering' && phase !== 'unlinked';
	useEffect(() => {
		if (!needsCatalogue) {
			return undefined;
		}
		let cancelled = false;
		setCatalogue({ status: 'loading' });

		api.getCatalogue(withProduct && shopName ? productId : 0).then(
			(answer) => {
				if (cancelled) {
					return;
				}
				const products = Array.isArray(answer?.products)
					? answer.products
					: [];
				setCatalogue({
					status: 'ready',
					products,
					suggestedId:
						typeof answer?.suggested_id === 'string'
							? answer.suggested_id
							: '',
				});
				setChoice(startChoice(products, answer?.suggested_id || ''));
			},
			(error) => {
				if (!cancelled) {
					setCatalogue({
						status: 'failed',
						message: describeError(error).message,
					});
				}
			}
		);

		return () => {
			cancelled = true;
		};
	}, [api, needsCatalogue, attempt, productId, withProduct, shopName]);

	// The model that is chosen, whole, and the environments to set it in.
	useEffect(() => {
		if (!choice.productId) {
			setDetail({ status: 'idle' });
			return undefined;
		}
		let cancelled = false;
		setDetail({ status: 'loading' });

		if (!environmentsRef.current) {
			const request = Promise.resolve().then(() => api.getEnvironments());
			environmentsRef.current = request;
			request.catch(() => {
				if (environmentsRef.current === request) {
					environmentsRef.current = null;
				}
			});
		}

		Promise.allSettled([
			api.getCatalogueProduct(choice.productId),
			environmentsRef.current,
		]).then(([model, list]) => {
			if (cancelled) {
				return;
			}
			if (model.status !== 'fulfilled') {
				setDetail({
					status: 'failed',
					message: describeError(model.reason).message,
				});
				return;
			}

			const start = lookOf(model.value);
			setInitial(start);
			setForm(start);
			setErrors({});
			setNotice(null);
			setEnvironments({
				list:
					list.status === 'fulfilled' && Array.isArray(list.value)
						? list.value
						: [],
				failed:
					list.status !== 'fulfilled' || !Array.isArray(list.value),
			});
			setDetail({ status: 'ready', product: model.value });
		});

		return () => {
			cancelled = true;
		};
	}, [api, choice.productId, detailAttempt]);

	const close = () => {
		if (!busy) {
			onClose();
		}
	};

	const products = catalogue.status === 'ready' ? catalogue.products : [];
	const row = products.find((item) => item.product_id === choice.productId);
	const model = detail.status === 'ready' ? detail.product : null;
	const ready =
		model !== null &&
		form !== null &&
		canCreate(initial, form) &&
		catalogue.status === 'ready';

	const pickType = (type) =>
		setChoice((current) => chooseType(products, current, type));
	const pickBrand = (brand) =>
		setChoice((current) => ({ ...current, brand, productId: '' }));
	const pickModel = (id) =>
		setChoice((current) => ({ ...current, productId: id }));
	const pickSuggestion = (item) =>
		setChoice({
			type: item.type,
			brand: brandKey(item),
			productId: item.product_id,
		});

	const toggle = (variantId) => {
		const result = toggleColor(form.colors, variantId);
		if (!result.colors) {
			if (result.reason === 'last') {
				setErrors((current) => ({
					...current,
					variants: __(
						'A viewer has to show at least one colour.',
						'arkid-catalogue-link'
					),
				}));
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

	/**
	 * Link a viewer that exists to the product. A link that fails leaves the
	 * viewer remembered, so that the next try links it.
	 */
	const link = async (viewer) => {
		setBusy('linking');
		setNotice(null);
		const result = await api.linkProduct(productId, viewer.id);
		setBusy('');

		if (!result.ok) {
			setKept(viewer);
			setPhase('unlinked');
			setNotice({
				status: 'error',
				message: result.message
					? sprintf(
							/* translators: 1: the name of a product of the shop, 2: what went wrong, in the words of the server or of ARkid */
							__(
								'The viewer exists, but it could not be linked to “%1$s”: %2$s',
								'arkid-catalogue-link'
							),
							shopName,
							result.message
						)
					: sprintf(
							/* translators: %s: the name of a product of the shop */
							__(
								'The viewer exists, but it could not be linked to “%s”.',
								'arkid-catalogue-link'
							),
							shopName
						),
			});
			return;
		}

		forgetCreated(productId);
		onLinked?.(result.data);
		onClose();
	};

	/**
	 * Run a request that must not run twice. Two presses of a button within one
	 * render both see a dialog that is not busy yet, and a viewer that is created
	 * twice counts twice against the plan, so the guard is not the state.
	 *
	 * @param {Function} task What to do.
	 */
	const exclusive = async (task) => {
		if (working.current) {
			return;
		}
		working.current = true;
		try {
			await task();
		} finally {
			working.current = false;
		}
	};

	const create = () =>
		exclusive(async () => {
			if (!ready) {
				return;
			}

			setBusy('creating');
			setErrors({});
			setNotice(null);

			let answer;
			try {
				answer = await api.createViewer(buildBody(model, form));
			} catch (error) {
				const said = describeError(error);
				setBusy('');
				setErrors(said.errors);
				setNotice({
					status: 'error',
					// The browser's own words ("You are probably offline.") say
					// nothing about the viewer; the site may have made it.
					message: isAnswerLost(error)
						? __(
								'No answer came back, so the viewer may have been created. Check WooCommerce → ARkid Viewers before you try again: a second try can make a second viewer.',
								'arkid-catalogue-link'
							)
						: said.message ||
							__(
								'The viewer could not be created.',
								'arkid-catalogue-link'
							),
				});
				setPhase('form');
				return;
			}

			const embed = answer?.embed || {};
			const label =
				(typeof answer?.label === 'string' && answer.label) ||
				viewerName(embed);
			const viewer = {
				id: String(embed.embed_id || ''),
				// How the picker names it; a sentence says "Brand Model".
				label,
				name: viewerName(embed) || label,
				embed,
			};
			setMade(viewer);
			onCreated?.({ embed, label: viewer.label });

			if (withProduct) {
				// Before anything else can go wrong: the viewer is real now.
				rememberCreated(productId, viewer.id);
			}
			if (mode === 'list' && withProduct) {
				await link(viewer);
				return;
			}

			setBusy('');
			setPhase('created');
		});

	const another = () => {
		forgetCreated(productId);
		setKept(null);
		setNotice(null);
		setPhase('form');
	};

	const title = shopName
		? sprintf(
				/* translators: %s: the name of a product of the shop */
				__('Create a viewer for “%s”', 'arkid-catalogue-link'),
				shopName
			)
		: __('Create a viewer', 'arkid-catalogue-link');

	const planNote = __(
		'Creating a viewer can count against your ARkid plan.',
		'arkid-catalogue-link'
	);

	const heading = (text) => (
		<h2
			className="arkid-catalogue-link__create-heading"
			tabIndex={-1}
			ref={headingRef}
		>
			{text}
		</h2>
	);

	let body;
	if (phase === 'recovering') {
		body = (
			<p className="arkid-catalogue-link__look-loading" role="status">
				<Spinner />
				{__('Looking for the viewer…', 'arkid-catalogue-link')}
			</p>
		);
	} else if (phase === 'unlinked') {
		body = (
			<div className="arkid-catalogue-link__create-step">
				{heading(
					__(
						'A viewer is waiting for this product',
						'arkid-catalogue-link'
					)
				)}
				<Notice status={notice?.status || 'info'} isDismissible={false}>
					{notice?.message ||
						sprintf(
							/* translators: %s: the name of a product of the shop */
							__(
								'You created a viewer for “%s” and it is not linked to it yet. Link it instead of creating another one.',
								'arkid-catalogue-link'
							),
							shopName
						)}
				</Notice>
				<p className="arkid-catalogue-link__create-viewer-name">
					<strong>{kept.name}</strong>
				</p>
				{mode === 'metabox' ? (
					<p className="description">
						{__(
							'It is linked when you update the product.',
							'arkid-catalogue-link'
						)}
					</p>
				) : null}
				<div className="arkid-catalogue-link__look-actions">
					<Button
						variant="primary"
						isBusy={busy === 'linking'}
						disabled={Boolean(busy)}
						accessibleWhenDisabled
						onClick={() => {
							if (mode === 'metabox') {
								onCreated?.({
									embed: kept.embed || { embed_id: kept.id },
									label: kept.label,
								});
								onClose();
								return;
							}
							exclusive(() => link(kept));
						}}
					>
						{linkLabel(busy, mode)}
					</Button>
					<Button
						variant="secondary"
						disabled={Boolean(busy)}
						onClick={another}
					>
						{__('Create another viewer', 'arkid-catalogue-link')}
					</Button>
					<Button variant="tertiary" onClick={close}>
						{__('Close', 'arkid-catalogue-link')}
					</Button>
				</div>
			</div>
		);
	} else if (phase === 'created') {
		body = (
			<div className="arkid-catalogue-link__create-step">
				{heading(__('The viewer was created', 'arkid-catalogue-link'))}
				<Notice status="success" isDismissible={false}>
					{sprintf(
						/* translators: %s: the name of the viewer, brand and model */
						__('Created the viewer “%s”.', 'arkid-catalogue-link'),
						made?.name || ''
					)}
				</Notice>
				<p>{whereItWent(mode)}</p>
				<div className="arkid-catalogue-link__look-actions">
					<Button variant="primary" onClick={close}>
						{__('Close', 'arkid-catalogue-link')}
					</Button>
				</div>
			</div>
		);
	} else if (catalogue.status === 'loading') {
		body = (
			<p className="arkid-catalogue-link__look-loading" role="status">
				<Spinner />
				{__('Loading the catalogue…', 'arkid-catalogue-link')}
			</p>
		);
	} else if (catalogue.status === 'failed') {
		body = (
			<>
				<Notice status="error" isDismissible={false}>
					{catalogue.message ||
						__(
							'The ARkid catalogue could not be loaded.',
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
	} else if (products.length === 0) {
		body = (
			<Notice status="info" isDismissible={false}>
				{__(
					'The ARkid catalogue has no products your account can make a viewer of.',
					'arkid-catalogue-link'
				)}
			</Notice>
		);
	} else if (phase === 'confirm') {
		const shown = enabledVariants(form.colors);
		body = (
			<div className="arkid-catalogue-link__look">
				<div className="arkid-catalogue-link__look-form">
					{heading(__('Create this viewer?', 'arkid-catalogue-link'))}
					<dl className="arkid-catalogue-link__create-summary">
						<dt>{__('Model', 'arkid-catalogue-link')}</dt>
						<dd>{modelName(model.brand_name, model.name)}</dd>
						<dt>{__('Type', 'arkid-catalogue-link')}</dt>
						<dd>{typeWords()[model.type]?.title || model.type}</dd>
						<dt>{__('Colours shown', 'arkid-catalogue-link')}</dt>
						<dd>
							{form.colors
								.filter((color) => color.enabled)
								.map((color) => color.name)
								.join(', ')}{' '}
							(
							{sprintf(
								/* translators: 1: how many colours the viewer shows, 2: how many colours the model has */
								__('%1$s of %2$s', 'arkid-catalogue-link'),
								shown.length,
								form.colors.length
							)}
							)
						</dd>
						{model.environment_editable !== false &&
						form.environment ? (
							<>
								<dt>
									{__('Environment', 'arkid-catalogue-link')}
								</dt>
								<dd>
									{environmentName(
										environments.list,
										form.environment
									)}
								</dd>
							</>
						) : null}
					</dl>
					<Notice status="warning" isDismissible={false}>
						{__(
							'Creating this viewer counts against your ARkid plan. If your plan has no room for it, ARkid refuses it and nothing is created.',
							'arkid-catalogue-link'
						)}
					</Notice>
					<p>{destination(withProduct ? mode : 'none', shopName)}</p>
					<div className="arkid-catalogue-link__look-actions">
						<Button
							variant="primary"
							isBusy={busy !== ''}
							disabled={busy !== ''}
							accessibleWhenDisabled
							onClick={create}
						>
							{createLabel(busy)}
						</Button>
						<Button
							variant="secondary"
							disabled={busy !== ''}
							onClick={() => setPhase('form')}
						>
							{__('Back', 'arkid-catalogue-link')}
						</Button>
					</div>
				</div>
				<CreatePreview product={model} />
			</div>
		);
	} else {
		const brands = brandsOf(products, choice.type);
		const models = productsOf(products, choice.type, choice.brand);
		const suggestions = products
			.filter((item) => item.suggested)
			.slice(0, SUGGESTIONS);
		const suggestedModels = models.filter((item) => item.suggested);
		const otherModels = models.filter((item) => !item.suggested);
		const option = (item) => (
			<option key={item.product_id} value={item.product_id}>
				{item.name}
			</option>
		);

		body = (
			<div className="arkid-catalogue-link__look">
				<div className="arkid-catalogue-link__look-form">
					{heading(__('Choose a model', 'arkid-catalogue-link'))}
					{notice ? (
						<Notice
							status={notice.status}
							onRemove={() => setNotice(null)}
						>
							{notice.message}
						</Notice>
					) : null}
					<p className="description">{planNote}</p>

					{suggestions.length ? (
						<div className="arkid-catalogue-link__suggestions">
							<p>
								<strong>
									{sprintf(
										/* translators: %s: the name of a product of the shop */
										__(
											'Suggested for “%s”',
											'arkid-catalogue-link'
										),
										shopName
									)}
								</strong>
							</p>
							<ul>
								{suggestions.map((item) => (
									<li key={item.product_id}>
										<Button
											variant="secondary"
											onClick={() => pickSuggestion(item)}
											aria-pressed={
												choice.productId ===
												item.product_id
											}
										>
											{modelName(
												item.brand_name,
												item.name
											)}
										</Button>
									</li>
								))}
							</ul>
						</div>
					) : null}

					<TypeChoice
						counts={typeCounts(products)}
						value={choice.type}
						onChange={pickType}
					/>

					<div className="arkid-catalogue-link__create-pair">
						<SelectControl
							__nextHasNoMarginBottom
							__next40pxDefaultSize
							label={__('Brand', 'arkid-catalogue-link')}
							value={choice.brand}
							onChange={pickBrand}
						>
							<option value="">
								{__('Choose a brand', 'arkid-catalogue-link')}
							</option>
							{brands.map((brand) => (
								<option key={brand} value={brand}>
									{brand === NO_BRAND
										? __('No brand', 'arkid-catalogue-link')
										: brand}
								</option>
							))}
						</SelectControl>
						<SelectControl
							__nextHasNoMarginBottom
							__next40pxDefaultSize
							label={__('Model', 'arkid-catalogue-link')}
							value={choice.productId}
							disabled={choice.brand === ''}
							onChange={pickModel}
						>
							<option value="">
								{__('Choose a model', 'arkid-catalogue-link')}
							</option>
							{suggestedModels.length ? (
								<optgroup
									label={__(
										'Suggested',
										'arkid-catalogue-link'
									)}
								>
									{suggestedModels.map(option)}
								</optgroup>
							) : null}
							{suggestedModels.length && otherModels.length ? (
								<optgroup
									label={__(
										'Other models',
										'arkid-catalogue-link'
									)}
								>
									{otherModels.map(option)}
								</optgroup>
							) : (
								otherModels.map(option)
							)}
						</SelectControl>
					</div>

					{detail.status === 'loading' ? (
						<p
							className="arkid-catalogue-link__look-loading"
							role="status"
						>
							<Spinner />
							{__('Loading the model…', 'arkid-catalogue-link')}
						</p>
					) : null}
					{detail.status === 'failed' ? (
						<>
							<Notice status="error" isDismissible={false}>
								{detail.message ||
									__(
										'The model could not be loaded.',
										'arkid-catalogue-link'
									)}
							</Notice>
							<p>
								<Button
									variant="secondary"
									onClick={() =>
										setDetailAttempt(
											(current) => current + 1
										)
									}
								>
									{__('Try again', 'arkid-catalogue-link')}
								</Button>
							</p>
						</>
					) : null}
					{model ? (
						<LookForm
							form={form}
							initial={initial}
							embed={model}
							environments={environments.list}
							environmentsFailed={environments.failed}
							errors={errors}
							disabled={false}
							onToggleColor={toggle}
							onChange={change}
						/>
					) : null}

					<div className="arkid-catalogue-link__look-actions">
						<Button
							variant="primary"
							disabled={!ready}
							accessibleWhenDisabled
							onClick={() => setPhase('confirm')}
						>
							{__('Continue', 'arkid-catalogue-link')}
						</Button>
						<Button variant="tertiary" onClick={close}>
							{__('Cancel', 'arkid-catalogue-link')}
						</Button>
					</div>
				</div>
				<CreatePreview product={model || row || null} />
			</div>
		);
	}

	return (
		<Modal
			title={title}
			onRequestClose={close}
			className="arkid-catalogue-link__look-modal arkid-catalogue-link__create-modal"
			size="large"
			shouldCloseOnClickOutside={false}
		>
			{body}
		</Modal>
	);
}
