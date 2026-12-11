<?php
/**
 * WordPress Installer
 *
 * @package WordPress
 * @subpackage Administration
 */

// Confidence check.
if ( false ) {
	?>
<!DOCTYPE html>
<html lang="en-US">
<head>
	<meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
	<title>PHP nije aktivan</title>
</head>
<body>
	<h1>PHP nije aktivan</h1>
	<p>Brendy:CMS zahtijeva aktivan PHP na web-poslužitelju.</p>
</body>
</html>
	<?php
}

/**
 * We are installing WordPress.
 *
 * @since 1.5.1
 * @var bool
 */
define( 'WP_INSTALLING', true );

/** Load WordPress Bootstrap */
require_once dirname( __DIR__ ) . '/wp-load.php';

/** Load WordPress Administration Upgrade API */
require_once ABSPATH . 'wp-admin/includes/upgrade.php';

/** Load WordPress Translation Install API */
require_once ABSPATH . 'wp-admin/includes/translation-install.php';
require_once ABSPATH . 'wp-content/mu-plugins/brendy-cms/brendy-install.php';

/** Load wpdb */
require_once ABSPATH . WPINC . '/class-wpdb.php';

nocache_headers();
header( 'Referrer-Policy: no-referrer' );
if ( isset( $_GET['step'] ) && ( ! is_string( $_GET['step'] ) || ! in_array( $_GET['step'], array( '0', '1', '2' ), true ) ) ) { wp_die( 'Neispravan korak instalacije.', 'Brendy:CMS', array( 'response' => 400 ) ); }
$step = isset( $_GET['step'] ) ? (int) $_GET['step'] : 0;
if ( isset( $_REQUEST['language'] ) && ! is_string( $_REQUEST['language'] ) ) { wp_die( 'Neispravan jezik instalacije.', 'Brendy:CMS', array( 'response' => 400 ) ); }
if ( 2 === $step && ! brendy_install_fields_valid( $_SERVER['REQUEST_METHOD'] ?? '', $_POST, array( 'weblog_title', 'user_name', 'admin_email' ), array( 'admin_password', 'admin_password2', 'blog_public', 'language' ) ) ) { wp_die( 'Neispravan zahtjev za instalaciju.', 'Brendy:CMS', array( 'response' => 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) ? 400 : 405 ) ); }

/**
 * Display installation header.
 *
 * @since 2.5.0
 *
 * @param string $body_classes Class attribute values for the body tag.
 */
function display_header( $body_classes = '' ) {
	brendy_install_header( 'Instalacija web-stranice' );
} // End display_header().

/**
 * Displays installer setup form.
 *
 * @since 2.8.0
 *
 * @global wpdb $wpdb WordPress database abstraction object.
 *
 * @param string|null $error Error message to display, if any.
 */
function display_setup_form( $error = null ) {
	global $wpdb, $language;

	$user_table = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->users ) ) ) !== null );

	// Ensure that sites appear in search engines by default.
	$blog_public = 1;
	if ( isset( $_POST['weblog_title'] ) ) {
		$blog_public = ( isset( $_POST['blog_public'] ) && '0' === $_POST['blog_public'] ) ? 0 : 1;
	}

	$weblog_title = is_string( $_POST['weblog_title'] ?? null ) ? trim( wp_unslash( $_POST['weblog_title'] ) ) : '';
	$user_name    = is_string( $_POST['user_name'] ?? null ) ? trim( wp_unslash( $_POST['user_name'] ) ) : '';
	$admin_email  = is_string( $_POST['admin_email'] ?? null ) ? trim( wp_unslash( $_POST['admin_email'] ) ) : '';

	if ( ! is_null( $error ) ) {
		?>
<h1><?php echo 'Dobro došli'; ?></h1>
<p class="message" role="alert"><?php echo wp_kses( $error, array( 'code' => array() ) ); ?></p>
<?php } ?>
<form id="setup" method="post" action="install.php?step=2" novalidate="novalidate">
	<table class="form-table" role="presentation">
		<tr>
			<th scope="row"><label for="weblog_title"><?php echo 'Naziv web-stranice'; ?></label></th>
			<td><input name="weblog_title" type="text" id="weblog_title" size="25" value="<?php echo esc_attr( $weblog_title ); ?>" /></td>
		</tr>
		<tr>
			<?php if ( $user_table ) : ?>
				<th scope="row"><?php echo 'Korisničko ime'; ?></th>
				<td>
					<?php echo 'Korisnički računi već postoje.'; ?>
					<input name="user_name" type="hidden" value="admin" />
				</td>
			<?php else : ?>
				<th scope="row"><label for="user_login"><?php echo 'Korisničko ime'; ?></label></th>
				<td>
					<input name="user_name" type="text" id="user_login" size="25" aria-describedby="user-name-desc" value="<?php echo esc_attr( sanitize_user( $user_name, true ) ); ?>" />
					<p id="user-name-desc"><?php echo 'Dopušteni su alfanumerički znakovi, razmaci, podvlake, crtice, točke i znak @.'; ?></p>
				</td>
			<?php endif; ?>
		</tr>
		<?php if ( ! $user_table ) : ?>
        <tr>
            <th scope="row"><label for="pass1">Lozinka administratora</label></th>
            <td><input type="password" name="admin_password" id="pass1" autocomplete="new-password" spellcheck="false" aria-describedby="admin-password-desc" />
                <p id="admin-password-desc">Odaberite dugu, jedinstvenu lozinku (najmanje 12 znakova) ili ostavite oba polja prazna za automatsko generiranje sigurne lozinke.</p></td>
        </tr>
        <tr>
            <th scope="row"><label for="pass2">Ponovite lozinku</label></th>
            <td><input type="password" name="admin_password2" id="pass2" autocomplete="new-password" spellcheck="false" /></td>
        </tr>
		<?php endif; ?>
		<tr>
			<th scope="row"><label for="admin_email"><?php echo 'Administratorska e-adresa'; ?></label></th>
			<td><input name="admin_email" type="email" id="admin_email" size="25" aria-describedby="admin-email-desc" value="<?php echo esc_attr( $admin_email ); ?>" />
			<p id="admin-email-desc"><?php echo 'Provjerite točnost e-adrese prije nastavka.'; ?></p></td>
		</tr>
		<?php
			$has_action_blog_privacy_selector = has_action( 'blog_privacy_selector' );
			$blog_privacy_selector_title      = $has_action_blog_privacy_selector ? 'Vidljivost stranice' : 'Vidljivost u tražilicama';
			$fieldset_aria_describedby        = $has_action_blog_privacy_selector ? ' aria-describedby="options-site-visibility-description"' : '';
		?>
		<tr>
			<th scope="row"><?php echo esc_html( $blog_privacy_selector_title ); ?></th>
			<td>
				<fieldset<?php echo $fieldset_aria_describedby; ?>>
					<legend class="screen-reader-text"><?php echo esc_html( $blog_privacy_selector_title ); ?></legend>
					<?php
					if ( $has_action_blog_privacy_selector ) {
						?>
						<input id="blog-public" type="radio" name="blog_public" value="1" <?php checked( 1, $blog_public ); ?> />
						<label for="blog-public"><?php echo 'Dopusti indeksiranje stranice'; ?></label><br />
						<input id="blog-norobots" type="radio" name="blog_public" value="0" <?php checked( 0, $blog_public ); ?> />
						<label for="blog-norobots"><?php echo 'Zatraži od tražilica da ne indeksiraju ovu stranicu'; ?></label>
						<p id="options-site-visibility-description" class="description"><?php echo 'Ovaj zahtjev ne sprječava javni pristup sadržaju.'; ?></p>
						<?php
						/** This action is documented in wp-admin/options-reading.php */
						do_action( 'blog_privacy_selector' );
					} else {
						?>
						<input name="blog_public" type="checkbox" id="blog_public" aria-describedby="options-site-visibility-description" value="0" <?php checked( 0, $blog_public ); ?> />
						<label for="blog_public"><?php echo 'Zatraži od tražilica da ne indeksiraju ovu stranicu'; ?></label>
						<p id="options-site-visibility-description" class="description"><?php echo 'Ovaj zahtjev ne sprječava javni pristup sadržaju.'; ?></p>
					<?php } ?>
				</fieldset>
			</td>
		</tr>
	</table>
	<p class="step"><button type="submit" id="submit" name="Submit" value="1">Instaliraj Brendy:CMS</button></p>
	<input type="hidden" name="language" value="<?php echo esc_attr( $language ?? 'hr' ); ?>" />
</form>
	<?php
} // End display_setup_form().

// Let's check to make sure WP isn't already installed.
if ( is_blog_installed() ) {
	display_header();
	brendy_install_finish(
		'<h1>' . 'Sustav je već instaliran' . '</h1>' .
		'<p>' . __( 'Brendy:CMS već je instaliran. Nemojte brisati postojeće podatke bez potpune sigurnosne kopije. Za novu instalaciju koristite zasebnu bazu.' ) . '</p>' .
		'<p class="step"><a href="' . esc_url( wp_login_url() ) . '">' . 'Prijava administratora' . '</a></p>' .
		''
	);
}

/**
 * @global string   $wp_version              The WordPress version string.
 * @global string   $required_php_version    The minimum required PHP version string.
 * @global string[] $required_php_extensions The names of required PHP extensions.
 * @global string   $required_mysql_version  The minimum required MySQL version string.
 * @global wpdb     $wpdb                    WordPress database abstraction object.
 */
global $wp_version, $required_php_version, $required_php_extensions, $required_mysql_version, $wpdb;

$php_version   = PHP_VERSION;
$mysql_version = $wpdb->db_version();
$php_compat    = version_compare( $php_version, $required_php_version, '>=' );
$mysql_compat  = version_compare( $mysql_version, $required_mysql_version, '>=' ) || file_exists( WP_CONTENT_DIR . '/db.php' );

$requirements = array();
if ( ! $php_compat ) { $requirements[] = sprintf( 'Potreban je PHP %s ili noviji. Trenutačna verzija: %s.', esc_html( $required_php_version ), esc_html( $php_version ) ); }
if ( ! $mysql_compat ) { $requirements[] = sprintf( 'Potreban je MySQL %s ili kompatibilna baza. Trenutačna verzija: %s.', esc_html( $required_mysql_version ), esc_html( $mysql_version ) ); }
$compat = implode( '</p><p>', $requirements );

if ( ! $mysql_compat || ! $php_compat ) {
	display_header();
	brendy_install_finish( '<h1>Zahtjevi sustava nisu ispunjeni</h1><p>' . $compat . '</p>' );
}

if ( isset( $required_php_extensions ) && is_array( $required_php_extensions ) ) {
	$missing_extensions = array();

	foreach ( $required_php_extensions as $extension ) {
		if ( extension_loaded( $extension ) ) {
			continue;
		}

		$missing_extensions[] = sprintf( 'Nedostaje obvezna PHP ekstenzija: %s.', esc_html( $extension ) );
	}

	if ( count( $missing_extensions ) > 0 ) {
		display_header();
		brendy_install_finish( '<h1>Zahtjevi sustava nisu ispunjeni</h1><p>' . implode( '</p><p>', $missing_extensions ) . '</p>' );
	}
}

if ( ! is_string( $wpdb->base_prefix ) || '' === $wpdb->base_prefix ) {
	display_header();
	brendy_install_finish(
		'<h1>' . 'Pogreška konfiguracije' . '</h1>' .
		'<p>' . sprintf(
			/* translators: %s: wp-config.php */
			__( 'Your %s file has an empty database table prefix, which is not supported.' ),
			'<code>wp-config.php</code>'
		) . '</p>'
	);
}

// Set error message if DO_NOT_UPGRADE_GLOBAL_TABLES isn't set as it will break install.
if ( defined( 'DO_NOT_UPGRADE_GLOBAL_TABLES' ) ) {
	display_header();
	brendy_install_finish(
		'<h1>' . 'Pogreška konfiguracije' . '</h1>' .
		'<p>' . sprintf(
			/* translators: %s: DO_NOT_UPGRADE_GLOBAL_TABLES */
			__( 'The constant %s cannot be defined when installing Brendy:CMS.' ),
			'<code>DO_NOT_UPGRADE_GLOBAL_TABLES</code>'
		) . '</p>'
	);
}

/**
 * @global string    $wp_local_package Locale code of the package.
 * @global WP_Locale $wp_locale        WordPress date and time locale object.
 * @global wpdb      $wpdb             WordPress database abstraction object.
 */
$language = '';
if ( ! empty( $_REQUEST['language'] ) ) {
	$language = sanitize_locale_name( $_REQUEST['language'] );
} elseif ( isset( $GLOBALS['wp_local_package'] ) ) {
	$language = $GLOBALS['wp_local_package'];
}

$language = brendy_install_local_language( $language, get_available_languages() );
if ( '' !== $language && load_default_textdomain( $language ) ) { $GLOBALS['wp_locale'] = new WP_Locale(); }

switch ( $step ) {
	case 0: // Step 0.
		if ( wp_can_install_language_pack() && empty( $language ) ) {
			$languages = wp_get_available_translations();
			if ( $languages ) {
				display_header( 'language-chooser' );
				echo '<form id="setup" method="post" action="?step=1">';
				wp_install_language_form( $languages );
				echo '</form>';
				break;
			}
		}

		// Deliberately fall through if we can't reach the translations API.

	case 1: // Step 1, direct link or from language chooser.
		if ( ! empty( $language ) ) {
			$loaded_language = wp_download_language_pack( $language );
			if ( $loaded_language ) {
				load_default_textdomain( $loaded_language );
				$GLOBALS['wp_locale'] = new WP_Locale();
			}
		}


		display_header();
		?>
<h1><?php echo 'Dobro došli'; ?></h1>
<p><?php _e( 'Dobro došli u Brendy:CMS. Unesite podatke za postavljanje web-stranice.' ); ?></p>

<h2><?php echo 'Podaci za instalaciju'; ?></h2>
<p><?php echo 'Unesite podatke web-stranice. Postavke možete naknadno promijeniti.'; ?></p>

		<?php
		display_setup_form();
		break;
	case 2:
		if ( ! empty( $language ) && load_default_textdomain( $language ) ) {
			$loaded_language      = $language;
			$GLOBALS['wp_locale'] = new WP_Locale();
		} else {
			$loaded_language = 'en_US';
		}

		if ( ! empty( $wpdb->error ) ) {
			display_header();
			brendy_install_finish( '<h1>Veza s bazom nije uspostavljena</h1><p>Provjerite postavke baze i pokušajte ponovno.</p>', 503 );
		}


		display_header();
		// Fill in the data we gathered.
		$weblog_title         = isset( $_POST['weblog_title'] ) ? trim( wp_unslash( $_POST['weblog_title'] ) ) : '';
		$user_name            = isset( $_POST['user_name'] ) ? trim( wp_unslash( $_POST['user_name'] ) ) : '';
		$admin_password       = isset( $_POST['admin_password'] ) ? wp_unslash( $_POST['admin_password'] ) : '';
		$admin_password_check = isset( $_POST['admin_password2'] ) ? wp_unslash( $_POST['admin_password2'] ) : '';
		$admin_email          = isset( $_POST['admin_email'] ) ? trim( wp_unslash( $_POST['admin_email'] ) ) : '';
		$public               = isset( $_POST['blog_public'] ) && '0' === $_POST['blog_public'] ? 0 : 1;

		// Check email address.
		$error = false;
		if ( empty( $user_name ) ) {
			// TODO: Poka-yoke.
			display_setup_form( 'Unesite valjano korisničko ime.' );
			$error = true;
		} elseif ( sanitize_user( $user_name, true ) !== $user_name ) {
			display_setup_form( 'Korisničko ime sadrži nedopuštene znakove.' );
			$error = true;
		} elseif ( $admin_password !== $admin_password_check ) {
			// TODO: Poka-yoke.
			display_setup_form( 'Lozinke se ne podudaraju. Unesite ih ponovno.' );
			$error = true;
		} elseif ( ! brendy_install_password_valid( $admin_password ) ) {
			display_setup_form( 'Lozinka mora sadržavati najmanje 12 znakova. Preporučujemo dugu jedinstvenu zaporku.' );
			$error = true;
		} elseif ( empty( $admin_email ) ) {
			// TODO: Poka-yoke.
			display_setup_form( 'Unesite e-adresu administratora.' );
			$error = true;
		} elseif ( ! is_email( $admin_email ) ) {
			// TODO: Poka-yoke.
			display_setup_form( 'E-adresa nije valjana. Primjer: <code>ime@example.com</code>.' );
			$error = true;
		}

		if ( false === $error ) {
			$wpdb->show_errors();
			$result = brendy_with_install_core_request( static fn() => brendy_install_with_defaults( static fn() => wp_install( $weblog_title, $user_name, $admin_email, $public, '', wp_slash( $admin_password ), $loaded_language ) ) );
			?>

<h1><?php echo 'Instalacija je dovršena'; ?></h1>

<p><?php _e( 'Brendy:CMS je uspješno instaliran.' ); ?></p>

<table class="form-table install-success">
	<tr>
		<th><?php echo 'Korisničko ime'; ?></th>
		<td><?php echo esc_html( sanitize_user( $user_name, true ) ); ?></td>
	</tr>
	<tr>
		<th><?php echo 'Lozinka'; ?></th>
		<td>
			<?php if ( ! empty( $result['password'] ) && empty( $admin_password_check ) ) : ?>
				<code><?php echo esc_html( $result['password'] ); ?></code><br />
			<?php endif; ?>
			<p><?php echo $result['password_message']; ?></p>
		</td>
	</tr>
</table>

<p class="step"><a class="button" href="<?php echo esc_url( wp_login_url() ); ?>"><?php echo 'Prijava administratora'; ?></a></p>

			<?php
		}
		break;
}

brendy_install_footer();
