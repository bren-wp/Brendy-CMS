<?php
/**
 * Retrieves and creates the wp-config.php file.
 *
 * The permissions for the base directory must allow for writing files in order
 * for the wp-config.php to be created using this page.
 *
 * @package WordPress
 * @subpackage Administration
 */

/**
 * We are installing.
 */
define( 'WP_INSTALLING', true );

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', dirname( __DIR__ ) . '/' );
}

/*
 * Check whether a wp-config.php file already exists, either in the WordPress root
 * or one level above it (but not as part of another installation).
 * This mirrors the lookup in wp-load.php.
 */
if ( file_exists( ABSPATH . 'wp-config.php' ) ) {
	$existing_config_location = 'root';
} elseif ( @file_exists( dirname( ABSPATH ) . '/wp-config.php' ) && ! @file_exists( dirname( ABSPATH ) . '/wp-settings.php' ) ) {
	$existing_config_location = 'parent';
} else {
	$existing_config_location = '';
}

if ( $existing_config_location ) {
	/*
	 * A configuration file already exists, so there is nothing to set up here.
	 * Load WordPress through that file, like any other request would, so that the
	 * site's locale is known and the message below can be translated.
	 */
	require_once ABSPATH . 'wp-load.php';

	nocache_headers();

	$message = 'Konfiguracija baze već postoji. Postojeće datoteke i podatke nemojte brisati. Provjerite konfiguraciju s administratorom hostinga i prije bilo kakve izmjene izradite sigurnosnu kopiju. Ako je konfiguracija valjana, <a href="install.php">provjerite stanje instalacije</a>.';

	wp_die( '<p>' . $message . '</p>', 409 );
}

/**
 * We are blissfully unaware of anything.
 */
define( 'WP_SETUP_CONFIG', true );

/**
 * Disable error reporting
 *
 * Set this to error_reporting( -1 ) for debugging
 */
error_reporting( 0 );

require ABSPATH . 'wp-settings.php';

/** Load WordPress Administration Upgrade API */
require_once ABSPATH . 'wp-admin/includes/upgrade.php';

/** Load WordPress Translation Installation API */
require_once ABSPATH . 'wp-admin/includes/translation-install.php';
require_once ABSPATH . 'wp-content/mu-plugins/brendy-cms/brendy-install.php';

nocache_headers();
header( 'Referrer-Policy: no-referrer' );

// Support wp-config-sample.php one level up, for the develop repo.
if ( file_exists( ABSPATH . 'wp-config-sample.php' ) ) {
	$config_file = file( ABSPATH . 'wp-config-sample.php' );
} elseif ( file_exists( dirname( ABSPATH ) . '/wp-config-sample.php' ) ) {
	$config_file = file( dirname( ABSPATH ) . '/wp-config-sample.php' );
} else {
	wp_die(
		sprintf(
			/* translators: %s: wp-config-sample.php */
			__( 'Sorry, I need a %s file to work from. Please re-upload this file to your Brendy:CMS installation.' ),
			'<code>wp-config-sample.php</code>'
		)
	);
}

if ( isset( $_GET['step'] ) && ( ! is_string( $_GET['step'] ) || ! in_array( $_GET['step'], array( '-1', '0', '1', '2' ), true ) ) ) { wp_die( 'Neispravan korak instalacije.', 'Brendy:CMS', array( 'response' => 400 ) ); }
$step = isset( $_GET['step'] ) ? (int) $_GET['step'] : -1;

/**
 * Display setup wp-config.php file header.
 *
 * @ignore
 * @since 2.3.0
 *
 * @param string|string[] $body_classes Class attribute values for the body tag.
 */
function setup_config_display_header( $body_classes = array() ) {
	brendy_install_header( 'Postavljanje baze podataka' );
} // End function setup_config_display_header();

/**
 * @global string    $wp_local_package Locale code of the package.
 * @global WP_Locale $wp_locale        WordPress date and time locale object.
 */
$language = '';
if ( isset( $_REQUEST['language'] ) && ! is_string( $_REQUEST['language'] ) ) { wp_die( 'Neispravan jezik instalacije.', 'Brendy:CMS', array( 'response' => 400 ) ); }
if ( ! empty( $_REQUEST['language'] ) ) {
	$language = preg_replace( '/[^a-zA-Z0-9_]/', '', $_REQUEST['language'] );
} elseif ( isset( $GLOBALS['wp_local_package'] ) ) {
	$language = $GLOBALS['wp_local_package'];
}

$language = brendy_install_local_language( $language, get_available_languages() );

switch ( $step ) {
	case -1:
		if ( wp_can_install_language_pack() && empty( $language ) ) {
			$languages = wp_get_available_translations();
			if ( $languages ) {
				setup_config_display_header( 'language-chooser' );
				echo '<h1 class="screen-reader-text">Dobro došli u Brendy:CMS</h1>';
				echo '<form id="setup" method="post" action="?step=0">';
				wp_install_language_form( $languages );
				echo '</form>';
				break;
			}
		}

		// Deliberately fall through if we can't reach the translations API.

	case 0:
		if ( ! empty( $language ) ) {
			$loaded_language = wp_download_language_pack( $language );
			if ( $loaded_language ) {
				load_default_textdomain( $loaded_language );
				$GLOBALS['wp_locale'] = new WP_Locale();
			}
		}

		setup_config_display_header();
		$step_1 = 'setup-config.php?step=1';
		if ( isset( $_REQUEST['noapi'] ) ) {
			$step_1 .= '&amp;noapi';
		}
		if ( ! empty( $loaded_language ) ) {
			$step_1 .= '&amp;language=' . $loaded_language;
		}
		?>
<h1>Postavljanje baze podataka</h1>
<p>Dobro došli u Brendy:CMS. Prije početka pripremite podatke za povezivanje:</p>
<ol><li>Naziv baze podataka</li><li>Korisničko ime baze</li><li>Lozinku baze</li><li>Adresu poslužitelja baze</li><li>Prefiks tablica</li></ol>
<p>Sustav će pokušati sigurno stvoriti lokalnu konfiguraciju bez prepisivanja postojeće datoteke. Ako nemate podatke, obratite se pružatelju hostinga.</p>
<p class="step"><a href="<?php echo $step_1; ?>" class="button button-large"><?php echo 'Nastavi'; ?></a></p>
		<?php
		break;

	case 1:
		load_default_textdomain( $language );
		$GLOBALS['wp_locale'] = new WP_Locale();

		setup_config_display_header();

		$autofocus = wp_is_mobile() ? '' : ' autofocus';
		?>
<h1>Postavljanje veze s bazom</h1>
<form method="post" action="setup-config.php?step=2">
	<p><?php echo 'Unesite podatke baze podataka koje ste dobili od pružatelja hostinga.'; ?></p>
	<table class="form-table" role="presentation">
		<tr>
			<th scope="row"><label for="dbname"><?php echo 'Naziv baze podataka'; ?></label></th>
			<td><input name="dbname" id="dbname" type="text" aria-describedby="dbname-desc" size="25" placeholder="brendy_cms"<?php echo $autofocus; ?> />
			<p id="dbname-desc"><?php _e( 'Naziv baze podataka za Brendy:CMS.' ); ?></p></td>
		</tr>
		<tr>
			<th scope="row"><label for="uname"><?php echo 'Korisničko ime baze'; ?></label></th>
			<td><input name="uname" id="uname" type="text" aria-describedby="uname-desc" size="25" placeholder="korisnik_baze" />
			<p id="uname-desc"><?php echo 'Korisnik baze podataka.'; ?></p></td>
		</tr>
		<tr>
			<th scope="row"><label for="pwd"><?php echo 'Lozinka baze'; ?></label></th>
			<td>
                <input name="pwd" id="pwd" type="password" aria-describedby="pwd-desc" autocomplete="off" spellcheck="false" />
				<p id="pwd-desc"><?php echo 'Unesite točnu lozinku baze podataka.'; ?></p>
			</td>
		</tr>
		<tr>
			<th scope="row"><label for="dbhost"><?php echo 'Poslužitelj baze'; ?></label></th>
			<td><input name="dbhost" id="dbhost" type="text" aria-describedby="dbhost-desc" size="25" value="localhost" />
			<p id="dbhost-desc">
			<?php
				/* translators: %s: localhost */
				echo 'Ako <code>localhost</code> ne radi, zatražite točnu adresu od pružatelja hostinga.';
			?>
			</p></td>
		</tr>
		<tr>
			<th scope="row"><label for="prefix"><?php echo 'Prefiks tablica'; ?></label></th>
			<td><input name="prefix" id="prefix" type="text" aria-describedby="prefix-desc" value="brendy_" size="25" />
			<p id="prefix-desc"><?php _e( 'Za više instalacija u istoj bazi odaberite različite prefikse tablica.' ); ?></p></td>
		</tr>
	</table>
		<?php
		if ( isset( $_GET['noapi'] ) ) {
			?>
<input name="noapi" type="hidden" value="1" /><?php } ?>
	<input type="hidden" name="language" value="<?php echo esc_attr( $language ); ?>" />
	<p class="step"><input name="submit" type="submit" value="<?php echo htmlspecialchars( 'Poveži bazu', ENT_QUOTES ); ?>" class="button button-large" /></p>
</form>
		<?php
		break;

	case 2:
		if ( ! brendy_install_fields_valid( $_SERVER['REQUEST_METHOD'] ?? '', $_POST, array( 'dbname', 'uname', 'pwd', 'dbhost', 'prefix' ), array( 'language', 'noapi' ) ) ) { wp_die( 'Neispravan zahtjev za postavljanje baze.', 'Brendy:CMS', array( 'response' => 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) ? 400 : 405 ) ); }
		load_default_textdomain( $language );
		$GLOBALS['wp_locale'] = new WP_Locale();

		$dbname = trim( wp_unslash( $_POST['dbname'] ) );
		$uname  = trim( wp_unslash( $_POST['uname'] ) );
		$pwd    = brendy_install_database_password( $_POST['pwd'] );
		$dbhost = trim( wp_unslash( $_POST['dbhost'] ) );
		$prefix = trim( wp_unslash( $_POST['prefix'] ) );

		$step_1  = 'setup-config.php?step=1';
		$install = 'install.php';
		if ( isset( $_REQUEST['noapi'] ) ) {
			$step_1 .= '&amp;noapi';
		}

		if ( ! empty( $language ) ) {
			$step_1  .= '&amp;language=' . $language;
			$install .= '?language=' . $language;
		} else {
			$install .= '?language=en_US';
		}

		$tryagain_link = '</p><p class="step"><a href="' . $step_1 . '" class="button button-large">' . 'Pokušaj ponovno' . '</a>';

		if ( empty( $prefix ) ) {
			wp_die( '<strong>Pogreška:</strong> Prefiks tablica ne smije biti prazan.' . $tryagain_link );
		}

		// Validate $prefix: it can only contain letters, numbers and underscores.
		if ( preg_match( '|[^a-z0-9_]|i', $prefix ) ) {
			wp_die( '<strong>Pogreška:</strong> Prefiks može sadržavati samo slova, brojeve i podvlaku.' . $tryagain_link );
		}

		// Test the DB connection.
		/**#@+
		 *
		 * @ignore
		 */
		define( 'DB_NAME', $dbname );
		define( 'DB_USER', $uname );
		define( 'DB_PASSWORD', $pwd );
		define( 'DB_HOST', $dbhost );
		/**#@-*/

		// Re-construct $wpdb with these new values.
		unset( $wpdb );
		require_wp_db();

		/*
		* The wpdb constructor bails when WP_SETUP_CONFIG is set, so we must
		* fire this manually. We'll fail here if the values are no good.
		*/
		$wpdb->db_connect();

		if ( ! empty( $wpdb->error ) ) {
			setup_config_display_header();
			brendy_install_finish( '<h1>Veza s bazom nije uspostavljena</h1><p>Provjerite podatke i dozvole korisnika baze.</p><p><a class="button" href="' . $step_1 . '">Pokušaj ponovno</a></p>', 503 );
		}

		$errors = $wpdb->suppress_errors();
		$wpdb->query( "SELECT $prefix" );
		$wpdb->suppress_errors( $errors );

		if ( ! $wpdb->last_error ) {
			// MySQL was able to parse the prefix as a value, which we don't want. Bail.
			wp_die( __( '<strong>Error:</strong> "Table Prefix" is invalid.' ) );
		}

		// Installation secrets are generated locally; fail closed if the CSPRNG is unavailable.
		try {
			$secret_keys = brendy_install_secrets();
		} catch ( Throwable $ex ) {
			wp_die( 'Sigurnosni ključevi nisu generirani. Provjerite kriptografske funkcije PHP-a i ponovite instalaciju.', 'Brendy:CMS', array( 'response' => 500 ) );
		}

		$key = 0;
		foreach ( $config_file as $line_num => $line ) {
			if ( str_starts_with( $line, '$table_prefix =' ) ) {
				$config_file[ $line_num ] = '$table_prefix = \'' . addcslashes( $prefix, "\\'" ) . "';\r\n";
				continue;
			}

			if ( ! preg_match( '/^define\(\s*\'([A-Z_]+)\',([ ]+)/', $line, $match ) ) {
				continue;
			}

			$constant = $match[1];
			$padding  = $match[2];

			switch ( $constant ) {
				case 'DB_NAME':
				case 'DB_USER':
				case 'DB_PASSWORD':
				case 'DB_HOST':
					$config_file[ $line_num ] = "define( '" . $constant . "'," . $padding . "'" . addcslashes( constant( $constant ), "\\'" ) . "' );\r\n";
					break;
				case 'DB_CHARSET':
					if ( 'utf8mb4' === $wpdb->charset || ( ! $wpdb->charset ) ) {
						$config_file[ $line_num ] = "define( '" . $constant . "'," . $padding . "'utf8mb4' );\r\n";
					}
					break;
				case 'AUTH_KEY':
				case 'SECURE_AUTH_KEY':
				case 'LOGGED_IN_KEY':
				case 'NONCE_KEY':
				case 'AUTH_SALT':
				case 'SECURE_AUTH_SALT':
				case 'LOGGED_IN_SALT':
				case 'NONCE_SALT':
					$config_file[ $line_num ] = "define( '" . $constant . "'," . $padding . "'" . $secret_keys[ $key++ ] . "' );\r\n";
					break;
			}
		}
		unset( $line );

		if ( ! is_writable( ABSPATH ) ) :
			setup_config_display_header();
			?>
<p>
			<?php
			/* translators: %s: wp-config.php */
			printf( __( 'Unable to write to %s file.' ), '<code>wp-config.php</code>' );
			?>
</p>
<p id="configuration-description">
			<?php
			/* translators: %s: wp-config.php */
			printf( __( 'You can create the %s file manually and paste the following text into it.' ), '<code>wp-config.php</code>' );

			$config_text = '';

			foreach ( $config_file as $line ) {
				$config_text .= htmlentities( $line, ENT_COMPAT, 'UTF-8' );
			}
			?>
</p>
<p class="configuration-rules-label"><label for="configuration-text">
			<?php
			/* translators: %s: wp-config.php */
			printf( __( 'Configuration rules for %s:' ), '<code>wp-config.php</code>' );
			?>
	</label></p>
<textarea autocomplete="off" spellcheck="false" id="configuration-text" cols="98" rows="15" class="code" readonly="readonly" aria-describedby="configuration-description"><?php echo $config_text; ?></textarea>
<p><?php _e( 'After you&#8217;ve done that, click &#8220;Run the installation&#8221;.' ); ?></p>
<p class="step"><a href="<?php echo $install; ?>" class="button button-large"><?php echo 'Pokreni instalaciju'; ?></a></p>

			<?php
		else :
			/*
			 * If this file doesn't exist, then we are using the wp-config-sample.php
			 * file one level up, which is for the develop repo.
			 */
			if ( file_exists( ABSPATH . 'wp-config-sample.php' ) ) {
				$path_to_wp_config = ABSPATH . 'wp-config.php';
			} else {
				$path_to_wp_config = dirname( ABSPATH ) . '/wp-config.php';
			}

			$written = brendy_install_write_config( $path_to_wp_config, $config_file );
			$error_message = 'Konfiguracija nije spremljena. Provjerite dozvole mape i postoji li već konfiguracijska datoteka. Postojeća datoteka nije prepisana.';

			setup_config_display_header();

			if ( $written ) :
				?>
<h1 class="screen-reader-text">
				<?php
				/* translators: Hidden accessibility text. */
				_e( 'Successful database connection' );
				?>
</h1>
<p><?php _e( 'Veza s bazom podataka uspostavljena je. Sada možete pokrenuti instalaciju Brendy:CMS.' ); ?></p>

<p class="step"><a href="<?php echo $install; ?>" class="button button-large"><?php echo 'Pokreni instalaciju'; ?></a></p>
				<?php
			else :
				printf( '<p>%s</p>', $error_message );
			endif;
		endif;
		break;
} // End of the steps switch.
?>
<?php brendy_install_footer(); ?>
