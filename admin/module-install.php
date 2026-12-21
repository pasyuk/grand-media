<?php
defined( 'ABSPATH' ) || exit;

/** Module installation changes executable files, independently of preset management. */
function gmedia_can_manage_module_files( $capability = 'install_plugins' ) {
	return current_user_can( 'gmedia_module_manage' ) && current_user_can( $capability ) && ( ! defined( 'DISALLOW_FILE_MODS' ) || ! DISALLOW_FILE_MODS ) && wp_is_file_mod_allowed( 'gmedia_modules' );
}

function gmedia_valid_module_name( $module ) {
	return is_string( $module ) && 1 === preg_match( '/\A[A-Za-z0-9_-]+\z/', $module );
}

function gmedia_module_catalog_download( $module ) {
	if ( ! gmedia_valid_module_name( $module ) ) {
		return new WP_Error( 'invalid_module', __( 'Invalid module name.', 'grand-media' ) );
	}

	$modules = get_gmedia_modules( true );
	if ( empty( $modules['xml'][ $module ]['download'] ) ) {
		return new WP_Error( 'module_unavailable', __( 'The module package is unavailable.', 'grand-media' ) );
	}
	$entry = $modules['xml'][ $module ];
	if ( isset( $entry['status'] ) && 'premium' === (string) $entry['status'] && ! gmedia_has_premium_license() ) {
		return new WP_Error( 'module_license', __( 'A premium license is required to install this module.', 'grand-media' ) );
	}
	$download = (string) $entry['download'];
	if ( 'https' !== wp_parse_url( $download, PHP_URL_SCHEME ) ) {
		return new WP_Error( 'module_unavailable', __( 'The module package is unavailable.', 'grand-media' ) );
	}

	return $download;
}

/** Resolve the local module directory within the configured Gmedia uploads. */
function gmedia_module_file_root() {
	global $gmCore, $gmGallery;

	$path = $gmCore->upload['path'] . '/' . $gmGallery->options['folder']['module'];
	if ( ! wp_mkdir_p( $gmCore->upload['path'] ) ) {
		return new WP_Error( 'module_directory', __( 'Unable to access the module directory.', 'grand-media' ) );
	}
	$upload = realpath( $gmCore->upload['path'] );
	if ( false === $upload || ! wp_mkdir_p( $path ) ) {
		return new WP_Error( 'module_directory', __( 'Unable to access the module directory.', 'grand-media' ) );
	}
	$root = realpath( $path );
	if ( false === $root || 0 !== strpos( wp_normalize_path( $root ), trailingslashit( wp_normalize_path( $upload ) ) ) ) {
		return new WP_Error( 'module_directory', __( 'Invalid module directory.', 'grand-media' ) );
	}
	if ( ! wp_is_writable( $root ) ) {
		$gmCore->file_chmod( $root, 0755 );
		if ( ! wp_is_writable( $root ) ) {
			return new WP_Error( 'module_directory', __( 'The module directory is not writable.', 'grand-media' ) );
		}
	}

	return wp_normalize_path( $root );
}

/** Refuse linked directories and entries before moving or recursively deleting files. */
function gmedia_module_directory_is_safe( $path ) {
	$resolved = realpath( $path );
	if ( false === $resolved || ! is_dir( $path ) || is_link( $path ) || wp_normalize_path( $resolved ) !== wp_normalize_path( $path ) ) {
		return false;
	}
	try {
		$entries = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $path, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::SELF_FIRST );
		foreach ( $entries as $entry ) {
			if ( $entry->isLink() ) {
				return false;
			}
		}
	} catch ( UnexpectedValueException $error ) {
		return false;
	}

	return true;
}

function gmedia_module_destination( $root, $module ) {
	if ( ! gmedia_valid_module_name( $module ) ) {
		return new WP_Error( 'invalid_module', __( 'Invalid module name.', 'grand-media' ) );
	}
	$path = $root . '/' . $module;
	if ( is_link( $path ) || ( file_exists( $path ) && ! gmedia_module_directory_is_safe( $path ) ) ) {
		return new WP_Error( 'module_directory', __( 'Invalid module directory.', 'grand-media' ) );
	}

	return $path;
}

/** Serialize replacements and removals of local module directories. */
function gmedia_module_file_lock( $root ) {
	$path = $root . '/.gmedia-module.lock';
	if ( is_link( $path ) ) {
		return new WP_Error( 'module_lock', __( 'Unable to lock the module directory.', 'grand-media' ) );
	}
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- A local file handle is required for an advisory lock.
	$lock = @fopen( $path, 'c' );
	if ( ! $lock || ! flock( $lock, LOCK_EX ) ) {
		if ( $lock ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closing the local handle releases its advisory lock.
			fclose( $lock );
		}

		return new WP_Error( 'module_lock', __( 'Unable to lock the module directory.', 'grand-media' ) );
	}

	return $lock;
}

/** Validate a complete package before replacing an installed module. */
function gmedia_install_module_archive( $archive, $expected_module = '' ) {
	global $gmCore, $wp_filesystem;

	$root = gmedia_module_file_root();
	if ( is_wp_error( $root ) ) {
		return $root;
	}
	$filesystem = $gmCore->local_filesystem();
	$stage      = $root . '/.gmedia-module-' . wp_generate_uuid4();
	$package    = $stage . '/package';
	if ( ! $filesystem->mkdir( $stage, 0700 ) ) {
		return new WP_Error( 'module_directory', __( 'Unable to prepare the module directory.', 'grand-media' ) );
	}
	if ( ! $filesystem->mkdir( $package, 0700 ) ) {
		$filesystem->rmdir( $stage );
		return new WP_Error( 'module_directory', __( 'Unable to prepare the module directory.', 'grand-media' ) );
	}

	$previous_filesystem = $wp_filesystem;
	$lock               = null;
	$preserve_backup    = false;
	try {
		// Modules and uploaded files use local paths; preserve any configured WP transport.
		$wp_filesystem = $filesystem;
		require_once ABSPATH . 'wp-admin/includes/file.php';
		// Use WordPress's default permissions when no filesystem has been initialized.
		if ( ! defined( 'FS_CHMOD_DIR' ) ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- The core unzip API expects this WordPress constant.
			define( 'FS_CHMOD_DIR', ( fileperms( ABSPATH ) & 0777 ) | 0755 );
		}
		if ( ! defined( 'FS_CHMOD_FILE' ) ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- The core unzip API expects this WordPress constant.
			define( 'FS_CHMOD_FILE', ( fileperms( ABSPATH . 'index.php' ) & 0777 ) | 0644 );
		}
		$result = unzip_file( $archive, $package );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$entries = $filesystem->dirlist( $package, true, false );
		if ( ! is_array( $entries ) || 1 !== count( $entries ) ) {
			return new WP_Error( 'invalid_module', __( 'A module ZIP must contain one module directory.', 'grand-media' ) );
		}
		$module = (string) key( $entries );
		$source = $package . '/' . $module;
		if ( ! gmedia_valid_module_name( $module ) || ( '' !== $expected_module && $expected_module !== $module ) || ! gmedia_module_directory_is_safe( $source ) || ! is_file( $source . '/index.php' ) ) {
			return new WP_Error( 'invalid_module', __( 'Invalid module package.', 'grand-media' ) );
		}

		$lock = gmedia_module_file_lock( $root );
		if ( is_wp_error( $lock ) ) {
			return $lock;
		}
		$destination = gmedia_module_destination( $root, $module );
		if ( is_wp_error( $destination ) ) {
			return $destination;
		}
		$backup = $stage . '/previous';
		if ( is_dir( $destination ) && ! $filesystem->move( $destination, $backup ) ) {
			return new WP_Error( 'module_replace', __( 'Unable to replace the existing module.', 'grand-media' ) );
		}
		if ( ! $filesystem->move( $source, $destination ) ) {
			if ( is_dir( $backup ) && ! $filesystem->move( $backup, $destination ) ) {
				$preserve_backup = true;
				return new WP_Error( 'module_restore', __( 'The previous module was retained in the module staging directory.', 'grand-media' ) );
			}

			return new WP_Error( 'module_replace', __( 'Unable to install the module.', 'grand-media' ) );
		}

		return true;
	} finally {
		$wp_filesystem = $previous_filesystem;
		if ( is_resource( $lock ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closing the local handle releases its advisory lock.
			fclose( $lock );
		}
		if ( ! $preserve_backup && gmedia_module_directory_is_safe( $stage ) ) {
			$filesystem->delete( $stage, true );
		}
	}
}

function gmedia_delete_module_files( $module ) {
	global $gmCore;

	$root = gmedia_module_file_root();
	if ( is_wp_error( $root ) ) {
		return $root;
	}
	$lock = gmedia_module_file_lock( $root );
	if ( is_wp_error( $lock ) ) {
		return $lock;
	}
	try {
		$path = gmedia_module_destination( $root, $module );
		if ( is_wp_error( $path ) ) {
			return $path;
		}
		if ( ! is_dir( $path ) || ! $gmCore->local_filesystem()->delete( $path, true ) ) {
			return new WP_Error( 'module_delete', __( 'Unable to delete the module directory.', 'grand-media' ) );
		}

		return true;
	} finally {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closing the local handle releases its advisory lock.
		fclose( $lock );
	}
}
