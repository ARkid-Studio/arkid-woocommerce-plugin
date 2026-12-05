<?php
/**
 * How the shop stands with ARkid, in counts: how many products show a viewer,
 * how many more may have one, and what needs a look.
 *
 * The products are counted in the shop's own database in one query each; only
 * the matches and the quiet viewers need ARkid's answers, and each of those is
 * null when ARkid could not give it, so that a card can say less instead of
 * saying something wrong.
 *
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Admin\Overview;

use Arkid\CatalogueLink\Admin\ViewersListTable;
use Arkid\CatalogueLink\Links\AccountData;
use Arkid\CatalogueLink\Links\MatchResult;
use Arkid\CatalogueLink\Links\ProductLinks;
use Arkid\CatalogueLink\Links\ProductMatches;
use Arkid\CatalogueLink\Links\ProductStates;

defined( 'ABSPATH' ) || exit;

class Health {

	private ?int $linked = null;

	private ?int $attention = null;

	/**
	 * @var array<int|string, int>|null
	 */
	private ?array $by_viewer = null;

	public function __construct(
		private readonly AccountData $account,
		private readonly ProductStates $states,
		private readonly ProductMatches $matches
	) {}

	/**
	 * Products that have a viewer selected, whatever its state.
	 */
	public function linked(): int {
		return $this->linked ??= $this->states->linked();
	}

	/**
	 * Products whose viewer the product page cannot show: it is not synced, ARkid
	 * says it is gone, or (when the account's viewers are known) the account does
	 * not list it.
	 */
	public function attention(): int {
		return $this->attention ??= $this->states->attention_count( $this->account->embed_ids() );
	}

	/**
	 * Products that show a viewer on their page.
	 */
	public function live(): int {
		return max( 0, $this->linked() - $this->attention() );
	}

	/**
	 * How many products show each viewer, by lower-case viewer id.
	 *
	 * @return array<int|string, int>
	 */
	public function product_counts(): array {
		return $this->by_viewer ??= $this->states->by_viewer();
	}

	/**
	 * The products without a viewer that a viewer or a product of the catalogue
	 * matches by name, or null when the account could not be read.
	 */
	public function matches(): ?MatchResult {
		return $this->matches->result();
	}

	/**
	 * How many of the account's viewers no product shows, or null when the
	 * viewers are not known.
	 */
	public function unlinked_viewers(): ?int {
		$embeds = $this->account->embeds();
		if ( null === $embeds ) {
			return null;
		}

		$counts = $this->product_counts();
		$count  = 0;
		foreach ( $embeds as $embed ) {
			if ( ( $counts[ ProductLinks::key( $embed->embed_id ) ] ?? 0 ) <= 0 ) {
				++$count;
			}
		}

		return $count;
	}

	/**
	 * How many of the account's viewers had no interactions in the last 30 days,
	 * the period of the viewers list's "No interactions" view, or null when that is
	 * not known.
	 *
	 * When the page shows another period this is a second question to ARkid, one
	 * that `AccountData::stats()` does not ask after the first was not answered.
	 */
	public function quiet_viewers(): ?int {
		$embeds = $this->account->embeds();
		$stats  = null === $embeds ? null : $this->account->stats( ViewersListTable::STATS_DAYS );
		if ( null === $embeds || null === $stats ) {
			return null;
		}

		$interactions = $stats->interactions_by_embed();
		$count        = 0;
		foreach ( $embeds as $embed ) {
			if ( 0 === ( $interactions[ ProductLinks::key( $embed->embed_id ) ] ?? 0 ) ) {
				++$count;
			}
		}

		return $count;
	}
}
