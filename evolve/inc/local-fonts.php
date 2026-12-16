<?php

/*
    Google Fonts Stored on This Website
    ======================================= */

/*
    With "Load Google Fonts From This Website" checked in the Customizer, the font files are
    downloaded once into the uploads folder and the pages load them from there. Visitors then
    make no connection to Google to get the fonts.

    If the files can not be stored, the pages show the fallback font and the administrator
    gets a notice. The fonts are never loaded from Google while the option is checked.
    ======================================= */

if ( ! function_exists( 'evolve_local_fonts_enabled' ) ) {
	function evolve_local_fonts_enabled() {
		return evolve_theme_mod( 'evl_google_fonts_local', '0' ) == "1";
	}
}

/*
    Folder and Address of The Stored Fonts
    ======================================= */

if ( ! function_exists( 'evolve_local_fonts_folder' ) ) {
	function evolve_local_fonts_folder() {
		$uploads = wp_upload_dir( null, false );
		if ( ! empty( $uploads['error'] ) || empty( $uploads['basedir'] ) ) {
			return false;
		}

		return array(
			'dir' => trailingslashit( $uploads['basedir'] ) . 'evolve-fonts',
			'url' => set_url_scheme( trailingslashit( $uploads['baseurl'] ) . 'evolve-fonts' ),
		);
	}
}

/*
    Address of The Stored Stylesheet For a Google Fonts Address
    Returns false while the fonts are not stored
    ======================================= */

if ( ! function_exists( 'evolve_local_fonts_stylesheet' ) ) {
	function evolve_local_fonts_stylesheet( $google_url ) {
		$folder = evolve_local_fonts_folder();
		if ( ! $folder ) {
			update_option( 'evolve_local_fonts_error', __( 'The uploads folder of this website is not available.', 'evolve' ), false );

			return false;
		}

		$name = 'fonts-' . md5( $google_url ) . '.css';
		if ( file_exists( $folder['dir'] . '/' . $name ) ) {
			return $folder['url'] . '/' . $name;
		}

		// One attempt at a time, and a pause after a failed one: visitors must not wait for downloads again and again.
		if ( get_transient( 'evolve_local_fonts_wait' ) ) {
			return false;
		}
		set_transient( 'evolve_local_fonts_wait', 1, 10 * MINUTE_IN_SECONDS );

		$result = evolve_local_fonts_download( $google_url, $folder['dir'], $name );

		if ( is_wp_error( $result ) ) {
			if ( 'evolve_fonts_more' === $result->get_error_code() ) {
				// Many files: the next page view continues where this one stopped.
				delete_transient( 'evolve_local_fonts_wait' );
			} else {
				update_option( 'evolve_local_fonts_error', $result->get_error_message(), false );
			}

			return false;
		}

		delete_option( 'evolve_local_fonts_error' );
		delete_transient( 'evolve_local_fonts_wait' );

		return $folder['url'] . '/' . $name;
	}
}

/*
    Download The Stylesheet and Its Font Files
    ======================================= */

if ( ! function_exists( 'evolve_local_fonts_download' ) ) {
	function evolve_local_fonts_download( $google_url, $dir, $name ) {
		$start = microtime( true );

		require_once ABSPATH . 'wp-admin/includes/file.php';
		global $wp_filesystem;

		if ( ! wp_mkdir_p( $dir ) || ! wp_is_writable( $dir ) || ! WP_Filesystem() || ! is_object( $wp_filesystem ) ) {
			return new WP_Error( 'evolve_fonts_folder', sprintf( __( 'The folder %s is not writable.', 'evolve' ), $dir ) );
		}

		// Google sends the small WOFF2 files only to a browser it knows.
		$response = wp_remote_get( $google_url, array(
			'timeout'    => 8,
			'user-agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
		) );
		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'evolve_fonts_request', sprintf( __( 'This server could not reach Google Fonts: %s', 'evolve' ), $response->get_error_message() ) );
		}
		$css = wp_remote_retrieve_body( $response );
		if ( 200 !== (int) wp_remote_retrieve_response_code( $response ) || false === strpos( $css, '@font-face' ) ) {
			return new WP_Error( 'evolve_fonts_request', sprintf( __( 'Google Fonts answered with an error (%s). Check the fonts selected in the Customizer.', 'evolve' ), (int) wp_remote_retrieve_response_code( $response ) ) );
		}

		if ( ! preg_match_all( '#https://fonts\.gstatic\.com/[A-Za-z0-9_\-./%]+\.(woff2|woff|ttf)#', $css, $matches ) ) {
			return new WP_Error( 'evolve_fonts_request', __( 'Google Fonts sent no font files.', 'evolve' ) );
		}

		$replace = array();
		foreach ( array_unique( $matches[0] ) as $remote ) {
			$local = substr( md5( $remote ), 0, 10 ) . '-' . sanitize_file_name( basename( $remote ) );
			$path  = $dir . '/' . $local;

			if ( ! file_exists( $path ) ) {
				if ( microtime( true ) - $start > 15 ) {
					return new WP_Error( 'evolve_fonts_more', 'more files to download' );
				}
				$tmp = download_url( $remote, 8 );
				if ( is_wp_error( $tmp ) ) {
					return new WP_Error( 'evolve_fonts_request', sprintf( __( 'This server could not download a font file: %s', 'evolve' ), $tmp->get_error_message() ) );
				}
				if ( ! $wp_filesystem->move( $tmp, $path, true ) ) {
					$wp_filesystem->delete( $tmp );

					return new WP_Error( 'evolve_fonts_folder', sprintf( __( 'The folder %s is not writable.', 'evolve' ), $dir ) );
				}
				$wp_filesystem->chmod( $path, FS_CHMOD_FILE );
			}

			// The file name alone: the stylesheet is in the same folder, so the address of the website may change.
			$replace[ $remote ] = $local;
		}

		$css = strtr( $css, $replace );
		if ( false !== strpos( $css, 'fonts.gstatic.com' ) || false !== strpos( $css, '<' ) ) {
			return new WP_Error( 'evolve_fonts_request', __( 'Google Fonts sent a stylesheet that can not be stored.', 'evolve' ) );
		}

		if ( ! $wp_filesystem->put_contents( $dir . '/' . $name, $css, FS_CHMOD_FILE ) ) {
			return new WP_Error( 'evolve_fonts_folder', sprintf( __( 'The folder %s is not writable.', 'evolve' ), $dir ) );
		}

		return true;
	}
}

/*
    Notice For The Administrator When The Fonts Could Not Be Stored
    ======================================= */

if ( ! function_exists( 'evolve_local_fonts_notice_text' ) ) {
	function evolve_local_fonts_notice_text() {
		if ( ! current_user_can( 'edit_theme_options' ) || ! evolve_local_fonts_enabled() ) {
			return '';
		}
		$error = get_option( 'evolve_local_fonts_error', '' );
		if ( ! is_string( $error ) || '' === $error ) {
			return '';
		}

		return sprintf( __( 'Google Fonts could not be stored on this website: %s Your website shows a fallback font and loads nothing from Google. The download is tried again after you save the Customizer.', 'evolve' ), $error );
	}
}

if ( ! function_exists( 'evolve_local_fonts_admin_notice' ) ) {
	function evolve_local_fonts_admin_notice() {
		$text = evolve_local_fonts_notice_text();
		if ( '' !== $text ) {
			echo '<div class="notice notice-warning"><p>' . esc_html( $text ) . '</p></div>';
		}
	}
}
add_action( 'admin_notices', 'evolve_local_fonts_admin_notice' );

if ( ! function_exists( 'evolve_local_fonts_customizer_notice' ) ) {
	function evolve_local_fonts_customizer_notice() {
		$text = evolve_local_fonts_notice_text();
		if ( '' === $text ) {
			return;
		} ?>
        <script>
            wp.customize.bind('ready', function () {
                wp.customize.notifications.add(new wp.customize.Notification('evolve_local_fonts', {
                    type: 'warning',
                    message: <?php echo wp_json_encode( $text ); ?>
                }));
            });
        </script>
		<?php
	}
}
add_action( 'customize_controls_print_footer_scripts', 'evolve_local_fonts_customizer_notice' );

/*
    Try Again Right After The Customizer Is Saved
    ======================================= */

if ( ! function_exists( 'evolve_local_fonts_retry' ) ) {
	function evolve_local_fonts_retry() {
		delete_transient( 'evolve_local_fonts_wait' );
		delete_option( 'evolve_local_fonts_error' );
	}
}
add_action( 'customize_save_after', 'evolve_local_fonts_retry' );
