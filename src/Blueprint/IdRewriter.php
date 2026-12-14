<?php
/**
 * Turns the guide's example @id values into the site's own, keeping the guide's pattern.
 *
 * @package SchemaEditor
 */

declare(strict_types=1);

namespace JoeriVanhamel\SchemaEditor\Blueprint;

/**
 * The guide writes every @id on a fictional domain: "https://www.maraquinn.example/#organization" for the site,
 * "https://www.maraquinn.example/notes/when-to-rename/#article" for the page. The site's address is read from
 * the WebSite node and the page's from the node whose @id ends in "#webpage"; an @id on either becomes
 * "{{site.url}}#…" or "{{page.url}}#…". An @id on any other page of the example site (an author's profile,
 * another service) cannot be guessed and becomes a slot of its own.
 */
final class IdRewriter {

	/** Fragments that belong to the page, not the site, on a blueprint for the home page. */
	private const PAGE_FRAGMENTS = [ '#webpage', '#breadcrumb', '#primaryimage', '#image' ];

	private function __construct( private readonly string $site, private readonly string $page ) {
	}

	/**
	 * @param array<int,array<string,mixed>> $nodes The blueprint's @graph.
	 */
	public static function fromGraph( array $nodes ): self {
		$site = '';
		$page = '';
		foreach ( $nodes as $node ) {
			$id = is_string( $node['@id'] ?? null ) ? $node['@id'] : '';
			if ( '' === $site && ( in_array( 'WebSite', (array) ( $node['@type'] ?? [] ), true ) || str_ends_with( $id, '#website' ) ) ) {
				$site = self::base( is_string( $node['url'] ?? null ) ? $node['url'] : $id );
			}
			if ( '' === $page && str_ends_with( $id, '#webpage' ) ) {
				$page = is_string( $node['url'] ?? null ) ? $node['url'] : substr( $id, 0, -strlen( '#webpage' ) );
			}
		}
		if ( '' === $site && '' !== $page ) {
			$site = self::base( $page );
		}
		return new self( $site, '' !== $page ? $page : $site );
	}

	/**
	 * The scheme and host with a trailing slash: "https://www.example/".
	 */
	private static function base( string $url ): string {
		return preg_match( '#^(https?://[^/\#]+)#', $url, $m ) ? $m[1] . '/' : '';
	}

	/**
	 * The template form of an @id, or null when it points at another page and needs a source.
	 */
	public function rewrite( mixed $id ): ?string {
		if ( ! is_string( $id ) || '' === $this->site ) {
			return null;
		}
		// Only "page#fragment": "page/child/#service" is another page that happens to sit below this one.
		if ( $this->page !== $this->site && str_starts_with( $id, $this->page . '#' ) ) {
			return '{{page.url}}' . substr( $id, strlen( $this->page ) );
		}
		if ( ! str_starts_with( $id, $this->site ) ) {
			return null;
		}
		$rest = substr( $id, strlen( $this->site ) );
		if ( ! str_starts_with( $rest, '#' ) ) {
			return null;
		}
		if ( $this->page === $this->site && in_array( $rest, self::PAGE_FRAGMENTS, true ) ) {
			return '{{page.url}}' . $rest;
		}
		return '{{site.url}}' . $rest;
	}

	public function siteUrl(): string {
		return $this->site;
	}

	public function pageUrl(): string {
		return $this->page;
	}
}
