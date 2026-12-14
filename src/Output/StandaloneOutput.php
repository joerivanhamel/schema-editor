<?php
/**
 * Prints the plugin's own graph when Rank Math is not there to print it.
 *
 * @package SchemaEditor
 */

declare(strict_types=1);

namespace JoeriVanhamel\SchemaEditor\Output;

use JoeriVanhamel\SchemaEditor\Render\Context;
use JoeriVanhamel\SchemaEditor\Template\RequestContext;

/**
 * One <script type="application/ld+json"> with @context and @graph in wp_head. "merge" and "remove" operations
 * still work against nodes earlier templates added.
 */
final class StandaloneOutput {

	public function __construct( private readonly Engine $engine ) {
	}

	public function register(): void {
		add_action( 'wp_head', [ $this, 'print' ], 20 );
	}

	public function print(): void {
		$request = RequestContext::fromWordPress();
		$context = new Context( $request->postId ? get_post( $request->postId ) : null );
		$graph   = $this->engine->standaloneGraph( $request, $context );
		if ( [] === $graph ) {
			return;
		}
		$json = wp_json_encode(
			[
				'@context' => 'https://schema.org',
				'@graph'   => array_values( $graph ),
			],
			// JSON-LD is not HTML: a "<" inside a string could close the script element, so every "<" (and ">", "&")
			// is written as a \u escape (rulebook T-05).
			JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP
		);
		if ( false === $json ) {
			return;
		}
		echo '<script type="application/ld+json" class="schema-editor">' . $json . '</script>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON-LD, encoded above.
	}
}
