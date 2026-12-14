<?php
/**
 * Admin: editor (optimized for phones) and settings.
 *
 * @package ESEcom\Speisekarte
 */

namespace ESEcom\Speisekarte;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin pages.
 */
class Admin {

	const SLUG = 'esecom-speisekarte';

	const SLUG_SETTINGS = 'esecom-speisekarte-einstellungen';

	/**
	 * Hooks.
	 */
	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_bar_menu', array( __CLASS__, 'admin_bar' ), 80 );
		add_filter( 'admin_body_class', array( __CLASS__, 'body_class' ) );
		add_action( 'admin_menu', array( __CLASS__, 'reduce_menu_for_staff' ), 999 );
		add_filter( 'plugin_action_links_' . plugin_basename( ESECOM_SPEISEKARTE_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Menu entries.
	 */
	public static function menu(): void {
		add_menu_page(
			__( 'Menu', 'esecom-speisekarte' ),
			__( 'Menu', 'esecom-speisekarte' ),
			ESECOM_SPEISEKARTE_CAP,
			self::SLUG,
			array( __CLASS__, 'render_editor' ),
			'dashicons-food',
			3
		);

		add_submenu_page(
			self::SLUG,
			__( 'Edit menu', 'esecom-speisekarte' ),
			__( 'Edit', 'esecom-speisekarte' ),
			ESECOM_SPEISEKARTE_CAP,
			self::SLUG,
			array( __CLASS__, 'render_editor' )
		);

		add_submenu_page(
			self::SLUG,
			__( 'Menu – Settings', 'esecom-speisekarte' ),
			__( 'Settings', 'esecom-speisekarte' ),
			'manage_options',
			self::SLUG_SETTINGS,
			array( __CLASS__, 'render_settings' )
		);
	}

	/**
	 * Shortcut in the admin bar (also from the website on a phone).
	 *
	 * @param \WP_Admin_Bar $bar Admin bar.
	 */
	public static function admin_bar( \WP_Admin_Bar $bar ): void {
		if ( ! current_user_can( ESECOM_SPEISEKARTE_CAP ) ) {
			return;
		}

		$bar->add_node(
			array(
				'id'    => 'esecom-speisekarte',
				'title' => '<span class="ab-icon dashicons dashicons-food" style="top:2px"></span><span class="ab-label">' . esc_html__( 'Menu', 'esecom-speisekarte' ) . '</span>',
				'href'  => admin_url( 'admin.php?page=' . self::SLUG ),
			)
		);
	}

	/**
	 * Staff with only the "Menu editor" role see just the menu and their profile.
	 */
	public static function reduce_menu_for_staff(): void {
		if ( current_user_can( 'edit_posts' ) || ! current_user_can( ESECOM_SPEISEKARTE_CAP ) ) {
			return;
		}

		/**
		 * Admin menu pages hidden for staff with only the "Menu editor" role.
		 *
		 * @param string[] $slugs Menu slugs.
		 */
		foreach ( (array) apply_filters( 'esecom_speisekarte_staff_hidden_menus', array( 'index.php', 'upload.php', 'tools.php' ) ) as $slug ) {
			remove_menu_page( $slug );
		}
	}

	/**
	 * CSS class for the editor screen (full-screen layout on phones).
	 *
	 * @param string $classes Classes.
	 */
	public static function body_class( $classes ) {
		$screen = get_current_screen();

		if ( $screen && 'toplevel_page_' . self::SLUG === $screen->id ) {
			$classes .= ' esk-editor-screen';
		}

		return $classes;
	}

	/**
	 * "Settings" link in the plugin list.
	 *
	 * @param array $links Links.
	 */
	public static function action_links( array $links ): array {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=' . self::SLUG_SETTINGS ) ) . '">' . esc_html__( 'Settings', 'esecom-speisekarte' ) . '</a>' );

		return $links;
	}

	/**
	 * Scripts only on the plugin's own pages.
	 *
	 * @param string $hook Admin page.
	 */
	public static function assets( string $hook ): void {
		if ( 'toplevel_page_' . self::SLUG === $hook ) {
			wp_enqueue_style( 'esk-editor', ESECOM_SPEISEKARTE_URL . 'assets/css/editor.css', array(), esecom_speisekarte_asset_version( 'assets/css/editor.css' ) );
			wp_enqueue_script( 'esk-editor', ESECOM_SPEISEKARTE_URL . 'assets/js/editor.js', array( 'wp-api-fetch', 'wp-i18n' ), esecom_speisekarte_asset_version( 'assets/js/editor.js' ), true );
			wp_set_script_translations( 'esk-editor', 'esecom-speisekarte', ESECOM_SPEISEKARTE_DIR . 'languages' );
			wp_localize_script(
				'esk-editor',
				'eskEditor',
				array(
					'ns'          => Rest::NS,
					'settingsUrl' => current_user_can( 'manage_options' ) ? admin_url( 'admin.php?page=' . self::SLUG_SETTINGS ) : '',
					/**
					 * URL of the page that shows the menu on the website (linked in the editor).
					 *
					 * @param string $url URL or empty.
					 */
					'menuUrl'     => (string) apply_filters( 'esecom_speisekarte_page_url', '' ),
					'decimal'     => (string) Settings::get( 'dezimal' ),
					'currency'    => (string) Settings::get( 'waehrung' ),
					'locale'      => str_replace( '_', '-', get_user_locale() ),
				)
			);
		}

		if ( str_ends_with( $hook, '_page_' . self::SLUG_SETTINGS ) ) {
			wp_enqueue_media();
			wp_enqueue_script( 'esk-settings', ESECOM_SPEISEKARTE_URL . 'assets/js/settings.js', array( 'media-editor' ), esecom_speisekarte_asset_version( 'assets/js/settings.js' ), true );
		}
	}

	/**
	 * Editor (content is built by assets/js/editor.js).
	 */
	public static function render_editor(): void {
		if ( ! current_user_can( ESECOM_SPEISEKARTE_CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to edit the menu.', 'esecom-speisekarte' ) );
		}

		echo '<div class="wrap esk-wrap"><div id="esk-app" class="esk-app" aria-live="polite">'
			. '<p class="esk-loading">' . esc_html__( 'Loading menu …', 'esecom-speisekarte' ) . '</p>'
			. '</div><noscript>' . esc_html__( 'The editor needs JavaScript.', 'esecom-speisekarte' ) . '</noscript></div>';
	}

	/**
	 * Settings API.
	 */
	public static function register_settings(): void {
		register_setting(
			'esecom_speisekarte',
			Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( Settings::class, 'sanitize' ),
				'default'           => Settings::defaults(),
			)
		);

		$sections = array(
			'allgemein' => __( 'General', 'esecom-speisekarte' ),
			'preise'    => __( 'Prices', 'esecom-speisekarte' ),
			'druck'     => __( 'Print format', 'esecom-speisekarte' ),
			'texte'     => __( 'Texts in the PDF', 'esecom-speisekarte' ),
		);

		foreach ( $sections as $id => $title ) {
			add_settings_section( 'esk_' . $id, $title, '__return_false', self::SLUG_SETTINGS );
		}

		$fields = array(
			array( 'restaurant', __( 'Restaurant name', 'esecom-speisekarte' ), 'text', 'allgemein' ),
			array( 'farbe', __( 'Accent colour', 'esecom-speisekarte' ), 'color', 'allgemein' ),
			array( 'logo_id', __( 'Logo for the cover', 'esecom-speisekarte' ), 'logo', 'allgemein' ),
			array( 'waehrung', __( 'Currency symbol', 'esecom-speisekarte' ), 'currency', 'preise' ),
			array( 'waehrung_pos', __( 'Currency position', 'esecom-speisekarte' ), 'currency_pos', 'preise' ),
			array( 'dezimal', __( 'Decimal separator', 'esecom-speisekarte' ), 'decimal', 'preise' ),
			array( 'breite', __( 'Final width (mm)', 'esecom-speisekarte' ), 'number', 'druck' ),
			array( 'hoehe', __( 'Final height (mm)', 'esecom-speisekarte' ), 'number', 'druck' ),
			array( 'beschnitt', __( 'Bleed (mm)', 'esecom-speisekarte' ), 'number', 'druck' ),
			array( 'bogen', __( 'Print sheet with crop marks', 'esecom-speisekarte' ), 'sheet', 'druck' ),
			array( 'spalten', __( 'Columns', 'esecom-speisekarte' ), 'columns', 'druck' ),
			array( 'satzbreite', __( 'Text block width (mm)', 'esecom-speisekarte' ), 'measure', 'druck' ),
			array( 'punkte', __( 'Dotted line to the price', 'esecom-speisekarte' ), 'checkbox', 'druck' ),
			array( 'schrift', __( 'Font size', 'esecom-speisekarte' ), 'fontsize', 'druck' ),
			array( 'inhaltsseiten', __( 'Pages for the dishes', 'esecom-speisekarte' ), 'pages', 'druck' ),
			array( 'seitenzahlen', __( 'Page numbers', 'esecom-speisekarte' ), 'checkbox', 'druck' ),
			array( 'deckblatt', __( 'Cover page', 'esecom-speisekarte' ), 'checkbox', 'texte' ),
			array( 'deckblatt_titel', __( 'Title on the cover', 'esecom-speisekarte' ), 'text', 'texte' ),
			array( 'deckblatt_zusatz', __( 'Line at the bottom of the cover', 'esecom-speisekarte' ), 'text', 'texte' ),
			array( 'fusszeile', __( 'Closing line', 'esecom-speisekarte' ), 'text', 'texte' ),
			array( 'legende', __( 'Legend (additives/allergens)', 'esecom-speisekarte' ), 'textarea', 'texte' ),
		);

		foreach ( $fields as $f ) {
			add_settings_field(
				'esk_' . $f[0],
				$f[1],
				array( __CLASS__, 'render_field' ),
				self::SLUG_SETTINGS,
				'esk_' . $f[3],
				array(
					'key'       => $f[0],
					'type'      => $f[2],
					'label_for' => 'esk_' . $f[0],
				)
			);
		}
	}

	/**
	 * One settings field.
	 *
	 * @param array $args Field.
	 */
	public static function render_field( array $args ): void {
		$key   = $args['key'];
		$value = Settings::get( $key );
		$name  = Settings::OPTION . '[' . $key . ']';
		$id    = 'esk_' . $key;

		switch ( $args['type'] ) {
			case 'checkbox':
				printf( '<label><input type="checkbox" id="%s" name="%s" value="1" %s> %s</label>', esc_attr( $id ), esc_attr( $name ), checked( (bool) $value, true, false ), esc_html__( 'show', 'esecom-speisekarte' ) );
				break;

			case 'number':
				printf( '<input type="number" class="small-text" id="%s" name="%s" value="%s" min="0">', esc_attr( $id ), esc_attr( $name ), esc_attr( (string) $value ) );
				break;

			case 'color':
				printf( '<input type="color" id="%s" name="%s" value="%s">', esc_attr( $id ), esc_attr( $name ), esc_attr( (string) $value ) );
				break;

			case 'textarea':
				printf( '<textarea class="large-text" rows="5" id="%s" name="%s">%s</textarea>', esc_attr( $id ), esc_attr( $name ), esc_textarea( (string) $value ) );
				echo '<p class="description">' . esc_html__( 'Appears at the end of the menu. In a dish, enter the codes in the field "Labels", e.g. "1,3,A".', 'esecom-speisekarte' ) . '</p>';
				break;

			case 'currency':
				printf( '<input type="text" class="small-text" id="%s" name="%s" value="%s" maxlength="6">', esc_attr( $id ), esc_attr( $name ), esc_attr( (string) $value ) );
				echo '<p class="description">' . esc_html__( 'Shown next to the prices on the website, e.g. €, $, £ or CHF. Leave empty for no symbol.', 'esecom-speisekarte' ) . '</p>';
				break;

			case 'currency_pos':
				self::select(
					$id,
					$name,
					array(
						'after'  => __( 'After the price (12,90 €)', 'esecom-speisekarte' ),
						'before' => __( 'Before the price ($12.90)', 'esecom-speisekarte' ),
					),
					(string) $value
				);
				break;

			case 'decimal':
				self::select(
					$id,
					$name,
					array(
						',' => __( 'Comma (12,90)', 'esecom-speisekarte' ),
						'.' => __( 'Point (12.90)', 'esecom-speisekarte' ),
					),
					(string) $value
				);
				echo '<p class="description">' . esc_html__( 'Prices are written this way when you save the menu.', 'esecom-speisekarte' ) . '</p>';
				break;

			case 'sheet':
				$options = array( 'keiner' => __( 'No print sheet (final format only)', 'esecom-speisekarte' ) );
				foreach ( Settings::SHEETS as $k => $s ) {
					$options[ $k ] = $s[2];
				}
				self::select( $id, $name, $options, (string) $value );
				echo '<p class="description">' . esc_html__( 'The final format is placed in the middle of this sheet with bleed and crop marks. Print at actual size (100 %), then cut at the marks.', 'esecom-speisekarte' ) . '</p>';
				break;

			case 'measure':
				printf( '<input type="number" class="small-text" id="%s" name="%s" value="%s" min="0" max="400">', esc_attr( $id ), esc_attr( $name ), esc_attr( $value ? (string) $value : '' ) );
				echo '<p class="description">' . esc_html__( 'Width of the text block, centred. Empty or 0 = full width. With one column, a narrower block is easier to read (e.g. 130 mm on a 190 mm wide page).', 'esecom-speisekarte' ) . '</p>';
				break;

			case 'columns':
				self::select(
					$id,
					$name,
					array(
						'1' => '1',
						'2' => '2',
					),
					(string) $value
				);
				break;

			case 'fontsize':
				self::select(
					$id,
					$name,
					array(
						'auto'   => __( 'Automatic fit (recommended)', 'esecom-speisekarte' ),
						'klein'  => __( 'Small (more fits on a page)', 'esecom-speisekarte' ),
						'normal' => __( 'Normal', 'esecom-speisekarte' ),
						'gross'  => __( 'Large (easier to read)', 'esecom-speisekarte' ),
					),
					(string) $value
				);
				break;

			case 'pages':
				printf( '<input type="number" class="small-text" id="%s" name="%s" value="%s" min="0" max="20">', esc_attr( $id ), esc_attr( $name ), esc_attr( (string) $value ) );
				echo '<p class="description">' . esc_html__( 'Without the cover. With "Automatic fit", the largest font size is used at which all dishes fit on this number of pages. 0 = any number of pages.', 'esecom-speisekarte' ) . '</p>';
				break;

			case 'logo':
				$url = $value ? wp_get_attachment_image_url( (int) $value, 'medium' ) : '';
				printf(
					'<input type="hidden" id="%1$s" name="%2$s" value="%3$s"><img class="esk-logo-preview" src="%4$s" style="max-width:220px;background:%5$s;padding:8px;%6$s"> '
					. '<button type="button" class="button esk-logo-pick">%7$s</button> <button type="button" class="button-link esk-logo-remove" style="%6$s">%8$s</button>',
					esc_attr( $id ),
					esc_attr( $name ),
					esc_attr( (string) $value ),
					esc_url( (string) $url ),
					esc_attr( (string) Settings::get( 'farbe' ) ),
					$url ? '' : 'display:none',
					esc_html__( 'Choose logo', 'esecom-speisekarte' ),
					esc_html__( 'Remove', 'esecom-speisekarte' )
				);
				echo '<p class="description">' . esc_html__( 'A light version (white on transparent) for the coloured cover. Empty = the restaurant name as lettering.', 'esecom-speisekarte' ) . '</p>';
				break;

			default:
				printf( '<input type="text" class="regular-text" id="%s" name="%s" value="%s">', esc_attr( $id ), esc_attr( $name ), esc_attr( (string) $value ) );
		}
	}

	/**
	 * Select field.
	 *
	 * @param string $id      ID.
	 * @param string $name    Name.
	 * @param array  $options Optionen.
	 * @param string $value   Wert.
	 */
	private static function select( string $id, string $name, array $options, string $value ): void {
		printf( '<select id="%s" name="%s">', esc_attr( $id ), esc_attr( $name ) );
		foreach ( $options as $k => $label ) {
			printf( '<option value="%s" %s>%s</option>', esc_attr( (string) $k ), selected( $value, (string) $k, false ), esc_html( $label ) );
		}
		echo '</select>';
	}

	/**
	 * Settings page.
	 */
	public static function render_settings(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to change these settings.', 'esecom-speisekarte' ) );
		}

		$status = Pdf::status();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Menu – Settings', 'esecom-speisekarte' ); ?></h1>
			<p>
				<?php
				if ( $status['url'] ) {
					printf(
						/* translators: 1: number of pages, 2: format, 3: date and time */
						esc_html__( 'Current PDF: %1$d pages, %2$s, created on %3$s.', 'esecom-speisekarte' ),
						(int) $status['seiten'],
						esc_html( $status['format'] ),
						esc_html( mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $status['erstellt'] ) )
					);
					echo ' <a href="' . esc_url( $status['url'] ) . '" target="_blank">' . esc_html__( 'View', 'esecom-speisekarte' ) . '</a>';
					if ( $status['url_druck'] ) {
						echo ' · <a href="' . esc_url( $status['url_druck'] ) . '" target="_blank">' . esc_html__( 'Print version', 'esecom-speisekarte' ) . '</a>';
					}
				}
				?>
			</p>
			<p class="description"><?php esc_html_e( 'The PDFs are created again when you save these settings and whenever the menu is changed.', 'esecom-speisekarte' ); ?></p>
			<form action="options.php" method="post">
				<?php
				settings_fields( 'esecom_speisekarte' );
				do_settings_sections( self::SLUG_SETTINGS );
				submit_button();
				?>
			</form>
		</div>
		<?php
	}
}
