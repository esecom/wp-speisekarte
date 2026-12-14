<?php
/**
 * Website output: block "Menu" and the shortcodes [esecom_speisekarte] and [esecom_speisekarte_pdf].
 *
 * @package ESEcom\Speisekarte
 */

namespace ESEcom\Speisekarte;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Output on the website.
 */
class Frontend {

	/**
	 * Hooks.
	 */
	public static function init(): void {
		add_shortcode( 'esecom_speisekarte', array( __CLASS__, 'shortcode' ) );
		add_shortcode( 'esecom_speisekarte_pdf', array( __CLASS__, 'shortcode_pdf' ) );
		add_action( 'init', array( __CLASS__, 'register_assets' ) );
		add_action( 'init', array( __CLASS__, 'register_block' ) );
	}

	/**
	 * Register the stylesheet; it is only loaded together with the menu.
	 */
	public static function register_assets(): void {
		wp_register_style( 'esk-speisekarte', ESECOM_SPEISEKARTE_URL . 'assets/css/speisekarte.css', array(), esecom_speisekarte_asset_version( 'assets/css/speisekarte.css' ) );

		wp_register_script(
			'esk-speisekarte',
			ESECOM_SPEISEKARTE_URL . 'assets/js/speisekarte.js',
			array(),
			esecom_speisekarte_asset_version( 'assets/js/speisekarte.js' ),
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);

		// Accent colour from the settings; :where() keeps it overridable by the theme.
		$color = sanitize_hex_color( (string) Settings::get( 'farbe' ) );
		if ( $color ) {
			wp_add_inline_style( 'esk-speisekarte', ':where(.esk, .esk-pdf) { --esk-accent: ' . $color . '; }' );
		}
	}

	/**
	 * Block "Menu" (dynamic, rendered on the server).
	 */
	public static function register_block(): void {
		register_block_type(
			ESECOM_SPEISEKARTE_DIR . 'blocks/menu',
			array(
				'render_callback' => array( __CLASS__, 'render_block' ),
			)
		);

		$handle = generate_block_asset_handle( 'esecom-speisekarte/menu', 'editorScript' );
		wp_set_script_translations( $handle, 'esecom-speisekarte', ESECOM_SPEISEKARTE_DIR . 'languages' );
	}

	/**
	 * Render the block.
	 *
	 * @param array $attributes Block attributes.
	 */
	public static function render_block( array $attributes ): string {
		$html = self::shortcode(
			array(
				'navigation' => ! isset( $attributes['navigation'] ) || $attributes['navigation'] ? '1' : '0',
				'pdf'        => ! isset( $attributes['pdf'] ) || $attributes['pdf'] ? '1' : '0',
			)
		);

		return '<div ' . get_block_wrapper_attributes() . '>' . $html . '</div>';
	}

	/**
	 * [esecom_speisekarte navigation="1" pdf="1"]
	 *
	 * @param array|string $atts Attributes.
	 */
	public static function shortcode( $atts ): string {
		$atts = shortcode_atts(
			array(
				'navigation' => '1',
				'pdf'        => '1',
			),
			$atts,
			'esecom_speisekarte'
		);

		wp_enqueue_style( 'esk-speisekarte' );

		if ( '1' === $atts['navigation'] ) {
			wp_enqueue_script( 'esk-speisekarte' );
		}

		$data       = Repository::get();
		$categories = Repository::visible_categories( $data );
		$set        = Settings::all();

		if ( ! $categories ) {
			return '<p class="esk-leer">' . esc_html__( 'The menu is being updated at the moment.', 'esecom-speisekarte' ) . '</p>';
		}

		ob_start();
		?>
		<div class="esk">
			<?php if ( '1' === $atts['navigation'] && count( $categories ) > 1 ) : ?>
				<nav class="esk-nav" aria-label="<?php esc_attr_e( 'Menu categories', 'esecom-speisekarte' ); ?>">
					<ul>
						<?php foreach ( $categories as $category ) : ?>
							<li><a href="#<?php echo esc_attr( self::anchor( $category ) ); ?>"><?php echo esc_html( $category['titel'] ); ?></a></li>
						<?php endforeach; ?>
					</ul>
				</nav>
			<?php endif; ?>

			<?php foreach ( $categories as $category ) : ?>
				<section class="esk-kat" id="<?php echo esc_attr( self::anchor( $category ) ); ?>">
					<header class="esk-kat-kopf">
						<h2 class="esk-kat-titel"><?php echo esc_html( $category['titel'] ); ?></h2>
						<?php if ( '' !== $category['untertitel'] ) : ?>
							<p class="esk-kat-unter"><?php echo esc_html( $category['untertitel'] ); ?></p>
						<?php endif; ?>
					</header>
					<ul class="esk-liste">
						<?php foreach ( $category['gerichte'] as $dish ) : ?>
							<li class="esk-gericht">
								<?php if ( '' !== $dish['nr'] ) : ?>
									<span class="esk-nr"><?php echo esc_html( $dish['nr'] ); ?></span>
								<?php endif; ?>
								<span class="esk-text">
									<span class="esk-name"><?php echo esc_html( $dish['name'] ); ?>
										<?php if ( '' !== $dish['kennzeichnung'] ) : ?>
											<sup class="esk-kz"><?php echo esc_html( $dish['kennzeichnung'] ); ?></sup>
										<?php endif; ?>
									</span>
									<?php if ( '' !== $dish['beschreibung'] ) : ?>
										<span class="esk-besch"><?php echo esc_html( $dish['beschreibung'] ); ?></span>
									<?php endif; ?>
								</span>
								<span class="esk-preis"><?php echo esc_html( Settings::price_label( $dish['preis'] ) ); ?></span>
							</li>
						<?php endforeach; ?>
					</ul>
					<?php if ( '' !== $category['hinweis'] ) : ?>
						<p class="esk-hinweis"><?php echo esc_html( $category['hinweis'] ); ?></p>
					<?php endif; ?>
				</section>
			<?php endforeach; ?>

			<footer class="esk-fuss">
				<?php if ( '' !== $set['fusszeile'] ) : ?>
					<p><?php echo esc_html( $set['fusszeile'] ); ?></p>
				<?php endif; ?>
				<?php if ( '' !== trim( $set['legende'] ) ) : ?>
					<p class="esk-legende"><?php echo nl2br( esc_html( $set['legende'] ) ); ?></p>
				<?php endif; ?>
				<?php
				if ( '1' === $atts['pdf'] ) {
					echo self::shortcode_pdf(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in shortcode_pdf().
				}
				?>
			</footer>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * [esecom_speisekarte_pdf text="…"] – download link to the current PDF.
	 *
	 * @param array|string $atts Attributes.
	 */
	public static function shortcode_pdf( $atts = array() ): string {
		$atts   = shortcode_atts( array( 'text' => __( 'Menu as PDF', 'esecom-speisekarte' ) ), $atts, 'esecom_speisekarte_pdf' );
		$status = Pdf::status();

		if ( '' === $status['url'] ) {
			return '';
		}

		wp_enqueue_style( 'esk-speisekarte' );

		return sprintf(
			'<a class="esk-pdf" href="%s" target="_blank" rel="noopener">%s</a>',
			esc_url( $status['url'] ),
			esc_html( $atts['text'] )
		);
	}

	/**
	 * Anchor of a category.
	 *
	 * @param array $category Category.
	 */
	private static function anchor( array $category ): string {
		return 'karte-' . sanitize_title( $category['titel'] );
	}
}
