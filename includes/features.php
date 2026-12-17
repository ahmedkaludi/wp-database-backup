<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Log backup/restore messages when WP_DEBUG_LOG is enabled.
 *
 * @param string $message Log message.
 */
function wpdbbkp_log( $message ) {
	if ( defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Intentional backup operation logging.
		error_log( $message );
	}
}

/**
 * Whether the current user may import a site archive.
 *
 * On Multisite the archive is written into network-shared themes and plugins,
 * which only a Super Admin may modify. A single-site Administrator still uses
 * manage_options.
 *
 * @return bool
 */
function wpdbbkp_user_can_migrate_site() {
	if ( is_multisite() ) {
		return is_super_admin();
	}
	return current_user_can( 'manage_options' );
}

/**
 * Whether the current user may create, download, restore, or delete backups.
 *
 * On Multisite a backup covers the shared network database, so only a Super
 * Admin may run it. A single-site Administrator still uses manage_options.
 *
 * @return bool
 */
function wpdbbkp_user_can_manage_backups() {
	if ( is_multisite() ) {
		return is_super_admin();
	}
	return current_user_can( 'manage_options' );
}

/**
 * Whether this request is running on a Multisite sub-site.
 *
 * Scheduled backups have no logged-in user. Only the main site may dump or
 * restore the shared database.
 *
 * @return bool
 */
function wpdbbkp_is_multisite_subsite() {
	if ( ! is_multisite() ) {
		return false;
	}
	return (int) get_current_blog_id() !== (int) get_main_site_id();
}

/**
 * Admin URL for the Backups screen.
 *
 * On Multisite the screen is registered in Network Admin.
 *
 * @param array $args Query arguments. page defaults to wp-database-backup.
 * @return string
 */
function wpdbbkp_backup_admin_url( $args = array() ) {
	if ( ! is_array( $args ) ) {
		$args = array();
	}
	$args = array_merge(
		array(
			'page' => 'wp-database-backup',
		),
		$args
	);
	$base = is_multisite() ? network_admin_url( 'admin.php' ) : admin_url( 'admin.php' );
	return add_query_arg( $args, $base );
}

/**
 * Directory that holds chunked migration uploads.
 *
 * @return string
 */
function wpdbbkp_migration_temp_dir() {
	return wp_normalize_path( WP_CONTENT_DIR . '/uploads/wpdbbkp/temp' );
}

/**
 * .zip path confined to the migration temp directory.
 *
 * @param string $file_name Requested archive name.
 * @return string|WP_Error
 */
function wpdbbkp_migration_zip_path( $file_name ) {
	$file_name = wp_basename( str_replace( '\\', '/', (string) $file_name ) );
	$file_name = sanitize_file_name( $file_name );

	if ( '' === $file_name || ! preg_match( '/\.zip$/i', $file_name ) ) {
		return new WP_Error(
			'wpdbbkp_invalid_archive',
			esc_html__( 'Only a .zip backup can be uploaded.', 'wpdbbkp' )
		);
	}

	$temp_dir  = wpdbbkp_migration_temp_dir();
	$file_path = wp_normalize_path( $temp_dir . '/' . $file_name );
	$prefix    = trailingslashit( $temp_dir );

	if ( 0 !== strpos( $file_path, $prefix ) ) {
		return new WP_Error(
			'wpdbbkp_invalid_path',
			esc_html__( 'Invalid upload path.', 'wpdbbkp' )
		);
	}

	return $file_path;
}

/**
 * PHP and server-config names that execute code when written under themes or plugins.
 *
 * @param string $path Archive entry or file name.
 * @return bool
 */
function wpdbbkp_migration_entry_is_executable( $path ) {
	$base = strtolower( wp_basename( str_replace( '\\', '/', (string) $path ) ) );
	$base = preg_replace( '/::\$.*$/', '', $base );
	$base = rtrim( $base, ". \t" );
	if ( in_array( $base, array( '.htaccess', '.user.ini', '.php.ini' ), true ) ) {
		return true;
	}

	$extension = strtolower( pathinfo( $base, PATHINFO_EXTENSION ) );
	$blocked   = array( 'php', 'phtml', 'php3', 'php4', 'php5', 'php7', 'php8', 'phar', 'pht', 'phps' );

	return in_array( $extension, $blocked, true );
}

/**
 * Reject null bytes, parent-directory segments, and absolute paths.
 *
 * @param string $entry Zip entry name.
 * @return bool
 */
function wpdbbkp_migration_entry_is_unsafe( $entry ) {
	$entry = (string) $entry;
	if ( '' === $entry || false !== strpos( $entry, "\0" ) ) {
		return true;
	}

	$normalized = str_replace( '\\', '/', $entry );
	if ( isset( $normalized[0] ) && '/' === $normalized[0] ) {
		return true;
	}
	if ( preg_match( '#^[a-zA-Z]:#', $normalized ) ) {
		return true;
	}
	if ( preg_match( '#(^|/)\.\.(/|$)#', $normalized ) ) {
		return true;
	}

	return false;
}

/**
 * Whether a backup-relative path is inside themes or plugins.
 *
 * @param string $normalized_entry Path relative to the archive root.
 * @return bool
 */
function wpdbbkp_migration_entry_in_code_tree( $normalized_entry ) {
	$normalized_entry = ltrim( str_replace( '\\', '/', (string) $normalized_entry ), '/' );
	return (bool) preg_match( '#^wp-content/(plugins|themes)/#', $normalized_entry );
}

/**
 * Whether a destination is the shared plugins or themes directory, or inside it.
 *
 * @param string $destination Filesystem destination.
 * @return bool
 */
function wpdbbkp_path_is_under_code_dir( $destination ) {
	$destination = wp_normalize_path( $destination );
	$roots       = array(
		wp_normalize_path( WP_CONTENT_DIR . '/plugins' ),
		wp_normalize_path( WP_CONTENT_DIR . '/themes' ),
	);

	foreach ( $roots as $root ) {
		if ( $destination === $root || 0 === strpos( $destination, trailingslashit( $root ) ) ) {
			return true;
		}
	}

	return false;
}

/**
 * Strip the detected backup root from an archive entry.
 *
 * @param string $entry       Zip entry name.
 * @param string $root_folder Detected root, with a trailing slash.
 * @return string
 */
function wpdbbkp_migration_normalize_entry( $entry, $root_folder ) {
	$normalized  = str_replace( '\\', '/', (string) $entry );
	$root_folder = str_replace( '\\', '/', (string) $root_folder );

	if ( '' !== $root_folder && 0 === strpos( $normalized, $root_folder ) ) {
		$normalized = substr( $normalized, strlen( $root_folder ) );
	}

	return $normalized;
}

/**
 * Reject zip-slip paths and unauthorized executable files before extraction.
 *
 * @param ZipArchive $zip         Open archive.
 * @param string     $root_folder Detected backup root, including the trailing slash.
 * @return true|WP_Error
 */
function wpdbbkp_validate_migration_archive( $zip, $root_folder ) {
	$can_write_code = wpdbbkp_user_can_migrate_site();

	for ( $i = 0; $i < $zip->numFiles; $i++ ) {
		$entry = $zip->getNameIndex( $i );
		if ( ! is_string( $entry ) || wpdbbkp_migration_entry_is_unsafe( $entry ) ) {
			return new WP_Error(
				'wpdbbkp_unsafe_archive',
				esc_html__( 'The archive contains an unsafe path.', 'wpdbbkp' )
			);
		}

		$normalized = wpdbbkp_migration_normalize_entry( $entry, $root_folder );
		if ( wpdbbkp_migration_entry_in_code_tree( $normalized ) && wpdbbkp_migration_entry_is_executable( $normalized ) && ! $can_write_code ) {
			return new WP_Error(
				'wpdbbkp_executable_archive',
				esc_html__( 'The archive contains PHP or server-config files in themes or plugins, which only a network Super Admin can import.', 'wpdbbkp' )
			);
		}
	}

	return true;
}

// Anonimization code
add_filter('wpdbbkp_process_db_fields', 'bkpforwp_anonimize_database', 10, 3);
add_action('wp_ajax_wpdbbkp_check_extract_status', 'wpdbbkp_check_extract_status');
function wpdbbkp_check_extract_status(){
  if ( ! wpdbbkp_user_can_migrate_site() ) {
    wp_send_json_error( esc_html__( 'Permission denied.', 'wpdbbkp' ) );
    return;
  }
  if ( ! isset( $_POST['wpdbbkp_admin_security_nonce'] ) || ! wp_verify_nonce( wp_unslash( $_POST['wpdbbkp_admin_security_nonce'] ), 'wpdbbkp_ajax_check_nonce' ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce.
    wp_send_json_success( esc_html__( 'Invalid nonce check.', 'wpdbbkp' ) );
    return;
  }
  $get_progress = get_transient('wpdbbkp_track_progress');
  if($get_progress==false){
    wp_send_json_success(['success'=>1,'message'=>esc_html__('Starring Extraction Process', 'wpdbbkp')]);
  }else{
    if($get_progress=='Process Completed'){
      delete_transient('wpdbbkp_track_progress');
    }
    wp_send_json_success(['success'=>1,'message'=>$get_progress]);
  }
}

add_action('wp_ajax_wpdbbkp_upload_site_chunk', 'wpdbbkp_upload_site_chunk');
function wpdbbkp_upload_site_chunk() {
    if ( ! wpdbbkp_user_can_migrate_site() ) {
      wp_send_json_error( esc_html__( 'Permission denied.', 'wpdbbkp' ) );
      return;
    }
    if ( ! isset( $_POST['wpdbbkp_admin_security_nonce'] ) || ! wp_verify_nonce( wp_unslash( $_POST['wpdbbkp_admin_security_nonce'] ), 'wpdbbkp_ajax_check_nonce' ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce.
      wp_send_json_success( esc_html__( 'Invalid nonce check.', 'wpdbbkp' ) );
      return;
    }
    if ( ! isset( $_FILES['file'], $_POST['fileName'], $_POST['offset'] ) ) {
      wp_send_json_error( esc_html__( 'Invalid request.', 'wpdbbkp' ) );
    }

    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized in wpdbbkp_migration_zip_path().
    $file_path = wpdbbkp_migration_zip_path( wp_unslash( $_POST['fileName'] ) );
    if ( is_wp_error( $file_path ) ) {
      wp_send_json_error( $file_path->get_error_message() );
    }

    $upload_dir = wpdbbkp_migration_temp_dir();
    wp_mkdir_p( $upload_dir );

    $real_temp = realpath( $upload_dir );
    $real_dest = realpath( dirname( $file_path ) );
    if ( false === $real_temp || false === $real_dest || wp_normalize_path( $real_temp ) !== wp_normalize_path( $real_dest ) ) {
      wp_send_json_error( esc_html__( 'Invalid upload path.', 'wpdbbkp' ) );
    }

    wpdbbkp_protect_temp_directory( $upload_dir );
    wpdbbkp_deny_public_backup_access( $upload_dir );

    $chunk_tmp = isset( $_FILES['file']['tmp_name'] ) ? $_FILES['file']['tmp_name'] : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validated with is_uploaded_file().

    if ( empty( $chunk_tmp ) || ! is_uploaded_file( $chunk_tmp ) ) {
      wp_send_json_error( esc_html__( 'Invalid upload.', 'wpdbbkp' ) );
    }

    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents, WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Appending validated upload chunk.
    file_put_contents( $file_path, file_get_contents( $chunk_tmp ), FILE_APPEND );

  wp_send_json_success(esc_html__('Chunk uploaded successfully.', 'wpdbbkp'));
}
add_action('wp_ajax_wpdbbkp_extract_uploaded_site', 'wpdbbkp_extract_uploaded_site');
function wpdbbkp_extract_uploaded_site() {

  try {

      if ( ! wpdbbkp_user_can_migrate_site() ) {
        wp_send_json_error( esc_html__( 'Permission denied.', 'wpdbbkp' ) );
        return;
      }

      if ( ! isset( $_POST['wpdbbkp_admin_security_nonce'] ) || ! wp_verify_nonce( wp_unslash( $_POST['wpdbbkp_admin_security_nonce'] ), 'wpdbbkp_ajax_check_nonce' ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce.

        wp_send_json_success( esc_html__( 'Invalid nonce check.', 'wpdbbkp' ) );

        return;

      }

      // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- Required for large backup extraction.
      ini_set( 'max_execution_time', '0' );

      // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- Required for large backup extraction.
      set_time_limit( 0 );

      wpdbbkp_log( 'AJAX extraction started' );



      if (!isset($_POST['fileName'])) {

          throw new Exception("No file provided.");

      }



      $upload_dir = wpdbbkp_migration_temp_dir();

      // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized in wpdbbkp_migration_zip_path().
      $backup_file = wpdbbkp_migration_zip_path( wp_unslash( $_POST['fileName'] ) );
      if ( is_wp_error( $backup_file ) ) {
          throw new Exception( $backup_file->get_error_message() );
      }

      if (!file_exists($backup_file)) {

          throw new Exception("Backup file not found.");

      }



      $extract_path = $upload_dir . '/extracted/';

       $zip = new ZipArchive();

      if ($zip->open($backup_file) !== TRUE) {

          throw new Exception("Failed to open the ZIP archive.");

      }



      wpdbbkp_log("ZIP contains " . $zip->numFiles . " files");



      

      $root_folder = '';

      for ($i = 0; $i < $zip->numFiles; $i++) {

          $entry = $zip->getNameIndex($i);

          if ( ! is_string( $entry ) ) {
              continue;
          }

          $entry_for_root = str_replace( '\\', '/', $entry );

          if (preg_match('#^(.*?)/wp-content/#', $entry_for_root, $matches)) {

              $candidate = $matches[1] . '/';

              if ( ! wpdbbkp_migration_entry_is_unsafe( $candidate ) ) {
                  $root_folder = $candidate;
                  break;
              }

          }

      }

      wpdbbkp_log("Detected root folder: $root_folder");

      $archive_check = wpdbbkp_validate_migration_archive( $zip, $root_folder );
      if ( is_wp_error( $archive_check ) ) {
          $zip->close();
          wp_delete_file( $backup_file );
          if ( is_dir( $extract_path ) ) {
              wpdbbkp_delete_folder( $extract_path );
          }
          throw new Exception( $archive_check->get_error_message() );
      }

      wp_mkdir_p( $extract_path );

      

      for ($i = 0; $i < $zip->numFiles; $i++) {

          $entry = $zip->getNameIndex($i);

          if ( ! is_string( $entry ) ) {
              continue;
          }

          $normalized_entry = wpdbbkp_migration_normalize_entry( $entry, $root_folder );



          if (preg_match('#^wp-content/plugins/#', $normalized_entry) ||

              preg_match('#^wp-content/themes/#', $normalized_entry) ||

              (pathinfo($normalized_entry, PATHINFO_EXTENSION) === 'sql' && substr_count($normalized_entry, '/') === 0)

          ) {

            if ($zip->extractTo($extract_path, $entry)) {

                  set_transient('wpdbbkp_track_progress', $entry, 3600);

                  wpdbbkp_log("Successfully extracted: $entry");



              } else {

                  wpdbbkp_log("Extraction failed: $entry");

              }

          }

      }



      $zip->close();

      set_transient('wpdbbkp_track_progress', 'Extraction of files completed. Now taking live plugins & themes', 3600);

      $plugins_path = $extract_path . '/wp-content/plugins/';

      $themes_path = $extract_path . '/wp-content/themes/';

      

      // Move extracted files to wp-content

      $ignore_plugins = ['wp-database-backup'];



      if (file_exists($plugins_path)) {

          wpdbbkp_move_extracted_files($plugins_path, WP_CONTENT_DIR . '/plugins/', $ignore_plugins);

      } else {

          wpdbbkp_log("Plugins directory not found in extracted folder.");

      }



      if (file_exists($themes_path)) {

          wpdbbkp_move_extracted_files($themes_path, WP_CONTENT_DIR . '/themes/');

      } else {

          wpdbbkp_log("Themes directory not found in extracted folder OR extraction failed.");

      }



      // Process SQL file if found

      $sql_file = wpdbbkp_find_sql_file($extract_path);

      if ($sql_file) {

          set_transient('wpdbbkp_track_progress', 'Migrating Database...', 3600);

          $wp_config_prefix = wpdbbkp_get_wp_config_table_prefix();
          wpdbbkp_log("Sql File .".$sql_file);
          wpdbbkp_update_sql_table_prefix($sql_file);

          wpdbbkp_restore_database($sql_file);

      } else {

          wpdbbkp_log("No SQL file found in extracted folder.");

      }

     

      wpdbbkp_log("Extraction completed successfully");

      $wpdbbkp_folder = WP_CONTENT_DIR . '/uploads/wpdbbkp';
      if (file_exists($wpdbbkp_folder)) {
          wpdbbkp_delete_folder($wpdbbkp_folder);
          wpdbbkp_log("Deleted wpdbbkp folder after successful migration.");
      }
      set_transient('wpdbbkp_track_progress', 'Process Completed', 3600);
      wp_send_json_success(esc_html__('Plugins, Themes, Database & Table Prefix Updated!', 'wpdbbkp'));



  } catch (Exception $e) {

      wpdbbkp_log("Error: " . $e->getMessage());

      wp_send_json_error($e->getMessage());

  }

}

/**
 * Initialize WP_Filesystem API.
 *
 * @return bool
 */
function wpdbbkp_init_filesystem() {
	global $wp_filesystem;
	if ( ! empty( $wp_filesystem ) ) {
		return true;
	}
	if ( ! function_exists( 'WP_Filesystem' ) ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
	}
	return WP_Filesystem();
}

function wpdbbkp_delete_folder( $folder_path ) {
	if ( ! is_dir( $folder_path ) ) {
		return;
	}

	if ( ! wpdbbkp_init_filesystem() ) {
		return;
	}

	global $wp_filesystem;

	$files = array_diff( scandir( $folder_path ), array( '.', '..' ) );

	foreach ( $files as $file ) {
		$file_path = $folder_path . DIRECTORY_SEPARATOR . $file;
		if ( is_dir( $file_path ) ) {
			wpdbbkp_delete_folder( $file_path );
		} else {
			set_transient( 'wpdbbkp_track_progress', 'Cleaning : ' . $file_path, 3600 );
			$wp_filesystem->delete( $file_path );
		}
	}

	$wp_filesystem->rmdir( $folder_path );
}




function wpdbbkp_find_sql_file($directory) {

    $files = scandir($directory);

    foreach ($files as $file) {

        if (pathinfo($file, PATHINFO_EXTENSION) === 'sql') {

            return $directory . '/' . $file;

        }

    }

    return false;

}



function wpdbbkp_get_wp_config_table_prefix() {

    $config_file = ABSPATH . 'wp-config.php';
    wpdbbkp_log("[ERROR] Config Path: $config_file");
    if (!file_exists($config_file)) {

        return 'wp_';

    }

    $config_contents = file_get_contents($config_file);

    if (preg_match("/\$table_prefix\s*=\s*'([^']+)'/", $config_contents, $matches)) {

        return $matches[1];

    }

    return 'wp_';

}
function wpdbbkp_update_sql_table_prefix($sql_file) {
  if (!file_exists($sql_file)) {
      die( esc_html( sprintf(
          /* translators: %s: path to the SQL file */
          __( 'ERROR: SQL file not found: %s', 'wpdbbkp' ),
          $sql_file
      ) ) );
  }

  $sql_content = file_get_contents($sql_file);

  // Find wp-config.php
  $wp_config_path = wpdbbkp_find_wp_config();
  if (!$wp_config_path) {
      die(esc_html__("❌ ERROR: wp-config.php not found!\n", 'wpdbbkp'));
  }

  // Extract table prefix from wp-config.php
  $config_content = file_get_contents($wp_config_path);
  if (preg_match("/\\\$table_prefix\s*=\s*['\"]([^'\"]+)['\"]\s*;/", $config_content, $matches)) {
      $new_prefix = $matches[1];
      echo esc_html( sprintf(
          /* translators: %s: table prefix from wp-config.php */
          __( 'SUCCESS: Extracted new prefix from wp-config.php: %s', 'wpdbbkp' ),
          $new_prefix
      ) ) . "\n";
  } else {
      die(esc_html__("❌ ERROR: Could not extract table prefix from wp-config.php!\n", 'wpdbbkp'));
  }

  // Detect old prefix from the SQL file
  if (preg_match("/(CREATE TABLE|INSERT INTO|ALTER TABLE|UPDATE|DELETE FROM)\s+[`']?([a-zA-Z0-9]+?_)/i", $sql_content, $matches)) {
      $old_prefix = $matches[2];
      echo esc_html( sprintf(
          /* translators: %s: table prefix found in the SQL file */
          __( 'SUCCESS: Found old prefix in SQL file: %s', 'wpdbbkp' ),
          $old_prefix
      ) ) . "\n";
  } else {
      die(esc_html__("❌ ERROR: No table prefix found in the SQL file!\n", 'wpdbbkp'));
  }

  // Prevent replacing if old prefix is same as new prefix
  if ($old_prefix === $new_prefix) {
      die( esc_html( sprintf(
          /* translators: %s: table prefix */
          __( 'INFO: Old and new prefixes are the same (%s), no changes needed.', 'wpdbbkp' ),
          $old_prefix
      ) ) );
  }

  // Replace all occurrences of the old prefix with the new one
  $sql_content = preg_replace("/\b" . preg_quote($old_prefix, '/') . "/i", $new_prefix, $sql_content);

  // Write the updated content back to the SQL file
  file_put_contents($sql_file, $sql_content);

  echo esc_html( sprintf(
      /* translators: 1: old table prefix, 2: new table prefix, 3: path to SQL file */
      __( 'SUCCESS: Table prefix updated from %1$s to %2$s in %3$s!', 'wpdbbkp' ),
      $old_prefix,
      $new_prefix,
      $sql_file
  ) ) . "\n";
}

/**
* Finds the root wp-config.php file by checking parent directories.
*/
function wpdbbkp_find_wp_config() {
  $dir = __DIR__;

  while ($dir !== dirname($dir)) { // Keep going up until the root
      $config_path = $dir . '/wp-config.php';
      if (file_exists($config_path)) {
          return $config_path;
      }
      $dir = dirname($dir);
  }

  return false; // wp-config.php not found
}








function wpdbbkp_move_extracted_files( $source, $destination, $ignore = array() ) {
	if ( ! file_exists( $source ) || ! wpdbbkp_init_filesystem() ) {
		return;
	}

	global $wp_filesystem;

	wp_mkdir_p( $destination );

	$restrict_code = wpdbbkp_path_is_under_code_dir( $destination ) && ! wpdbbkp_user_can_migrate_site();
	$files         = array_diff( scandir( $source ), array( '.', '..' ) );
	foreach ( $files as $file ) {
		$src_file  = rtrim( $source, '/' ) . '/' . $file;
		$dest_file = rtrim( $destination, '/' ) . '/' . $file;

		if ( in_array( $file, $ignore, true ) ) {
			continue;
		}

		if ( $restrict_code && ! is_dir( $src_file ) && wpdbbkp_migration_entry_is_executable( $file ) ) {
			wpdbbkp_log( 'Skipped executable file: ' . $file );
			continue;
		}

		set_transient( 'wpdbbkp_track_progress', 'Copying: ' . $dest_file, 3600 );

		if ( is_dir( $src_file ) ) {
			if ( $restrict_code ) {
				wpdbbkp_move_extracted_files( $src_file, $dest_file, $ignore );
				continue;
			}
			if ( $wp_filesystem->exists( $dest_file ) ) {
				wpdbbkp_delete_directory( $dest_file );
			}
			$wp_filesystem->move( $src_file, $dest_file, true );
		} else {
			if ( $wp_filesystem->exists( $dest_file ) ) {
				$wp_filesystem->delete( $dest_file );
			}
			$wp_filesystem->move( $src_file, $dest_file, true );
		}
	}
}

function wpdbbkp_delete_directory( $dir ) {
	if ( ! wpdbbkp_init_filesystem() ) {
		return false;
	}

	global $wp_filesystem;

	if ( ! $wp_filesystem->exists( $dir ) ) {
		return false;
	}

	if ( ! $wp_filesystem->is_dir( $dir ) ) {
		return $wp_filesystem->delete( $dir );
	}

	$files = array_diff( scandir( $dir ), array( '.', '..' ) );
	foreach ( $files as $file ) {
		$file_path = $dir . DIRECTORY_SEPARATOR . $file;
		if ( $wp_filesystem->is_dir( $file_path ) ) {
			wpdbbkp_delete_directory( $file_path );
		} else {
			$wp_filesystem->delete( $file_path );
		}
	}

	return $wp_filesystem->rmdir( $dir );
}


function wpdbbkp_restore_database($sql_file) {

  global $wpdb;

  $new_site_url = get_site_url();



  if (!file_exists($sql_file)) {

      wpdbbkp_log("[ERROR] SQL file not found: $sql_file");

      return false;

  }



  $sql_content = file_get_contents($sql_file);

  if (!$sql_content) {

      wpdbbkp_log("[ERROR] Failed to read SQL file: $sql_file");

      return false;

  }



  // phpcs:disable WordPress.DB.DirectDatabaseQuery -- Direct $wpdb access required for SQL backup restore.
  // Fetch old site URL from wp_options before updating

  $old_site_url = $wpdb->get_var("SELECT option_value FROM {$wpdb->options} WHERE option_name = 'siteurl'");



  if (!$old_site_url) {

      wpdbbkp_log("[ERROR] Failed to fetch old site URL.");

      return false;

  }



  wpdbbkp_log("[INFO] Old Site URL detected: $old_site_url");



  // Split SQL statements properly

  $queries = preg_split('/;\s*\n/', $sql_content, -1, PREG_SPLIT_NO_EMPTY);



  // Tables to exclude (e.g., Users and Usermeta for security reasons)

  $excluded_tables = ['users','usermeta','options'];



  $wpdb->query('SET foreign_key_checks = 0'); // Disable FK checks

  $wpdb->query('START TRANSACTION'); // Start transaction



  try {

      foreach ($queries as $query) {

          $query = trim($query);

          if (empty($query)) continue;

          $query = str_replace('options','option_tmp',$query);

          // Check for CREATE TABLE and extract table name

          if (preg_match('/CREATE TABLE `([^`]*)`/', $query, $matches)) {

              $table_name = $matches[1];



              // Skip excluded tables

              foreach ($excluded_tables as $excluded) {

                  if (strpos($table_name, $excluded) !== false) {

                      wpdbbkp_log("[SKIPPED] Table excluded: $table_name");

                      continue 2;

                  }

              }



              // Drop existing table before restoring

              $wpdb->query( 'DROP TABLE IF EXISTS `' . esc_sql( $table_name ) . '`' );

              wpdbbkp_log("[DROPPED] Table: $table_name");

          }



          // Skip execution of queries for excluded tables

          foreach ($excluded_tables as $excluded) {

              if (strpos($query, $excluded) !== false) {

                  wpdbbkp_log("[SKIPPED] Query contains excluded table reference.");

                  continue 2;

              }

          }



          // Execute the query (dynamic SQL from backup; prepare cannot cover arbitrary statements).

          // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Restoring statements from trusted backup file.
          $result = $wpdb->query( $query );

          if ($result === false) {

              throw new Exception("[ERROR] Failed to execute query: " . $wpdb->last_error);

          }

      }







      // **Find and replace old URLs in all tables**

      $tables = $wpdb->get_results("SHOW TABLES", ARRAY_N);

      foreach ($tables as $table) {

          $table_name = esc_sql( $table[0] );



          // Skip excluded tables

          foreach ($excluded_tables as $excluded) {

              if (strpos($table_name, $excluded) !== false) {

                  wpdbbkp_log("[SKIPPED] URL Replacement in: $table_name");

                  continue 2;

              }

          }



          // Get all columns for the table

          // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name escaped with esc_sql().
          $columns = $wpdb->get_results( "SHOW COLUMNS FROM `{$table_name}`", ARRAY_A );

          foreach ($columns as $column) {

              $column_name = esc_sql( $column['Field'] );



              // Update all occurrences of old URL in text-based columns.
              $wpdb->query(
                  $wpdb->prepare(
                      "UPDATE `{$table_name}` SET `{$column_name}` = REPLACE(`{$column_name}`, %s, %s) WHERE `{$column_name}` LIKE %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table and column identifiers escaped with esc_sql().
                      $old_site_url,
                      $new_site_url,
                      '%' . $wpdb->esc_like( $old_site_url ) . '%'
                  )
              );

          }

      }



      $blogname = $wpdb->get_var("SELECT option_value FROM {$wpdb->prefix}option_tmp WHERE option_name = 'blogname'");

        if ($blogname) {

            $wpdb->query(

                $wpdb->prepare(

                    "UPDATE {$wpdb->prefix}options SET option_value = %s WHERE option_name = 'blogname'",

                    $blogname

                )

            );

            wpdbbkp_log("[SUCCESS] Updated wp_options with blogname from option_tmp");

        }
      $active_plugins = $wpdb->get_var("SELECT option_value FROM {$wpdb->prefix}option_tmp WHERE option_name = 'active_plugins'");

        if ($active_plugins) {

            $wpdb->query(

                $wpdb->prepare(

                    "UPDATE {$wpdb->prefix}options SET option_value = %s WHERE option_name = 'active_plugins'",

                    $active_plugins

                )

            );

            wpdbbkp_log("[SUCCESS] Updated wp_options with active_plugins from option_tmp");

        }

      $wpdb->query('COMMIT'); // Commit transaction

      wpdbbkp_log("[SUCCESS] Database restoration and URL replacement completed from: $sql_file");

      return true;



  } catch (Exception $e) {

      $wpdb->query('ROLLBACK'); // Rollback in case of an error

      wpdbbkp_log($e->getMessage());

      return false;

  } finally {

      $wpdb->query('SET foreign_key_checks = 1'); // Re-enable FK checks

  }

  // phpcs:enable WordPress.DB.DirectDatabaseQuery

}
function bkpforwp_anonimize_database($value, $table, $column)
{
  $enable_anonymization = get_option('bkpforwp_enable_anonymization', false);
  $anonymization_type = get_option('bkpforwp_anonymization_type', false);
  $enable_backup_encryption = get_option('bkpforwp_enable_backup_encryption', false);
  $anonymization_pass = get_option('bkpforwp_anonymization_pass', '');


  if (isset($enable_anonymization) && $enable_anonymization == 1) {
    global $wpdb;
    $bkpforwp_process_table = array($wpdb->prefix . 'options', $wpdb->prefix . 'users', $wpdb->prefix . 'usermeta', $wpdb->prefix . 'wc_customer_lookup', $wpdb->prefix . 'edd_customers', $wpdb->prefix . 'edd_customermeta');
    $bkpforwp_process_cols = array('mailserver_pass', 'mailserver_login', 'user_email', 'email', 'user_url', 'nickname', 'name', 'twitter', 'facebook', 'instagram', 'phone', 'mobile', 'address', 'city', 'zip', 'pincode', 'user_login', 'postcode', 'state', 'user_ip', 'ip_address');

    //Masking Logic
    if (isset($anonymization_type) && $anonymization_type == 'masked_data') {
      if (in_array($table, $bkpforwp_process_table)) {
        $check_str = implode(',', $bkpforwp_process_cols);
        if (stripos($check_str, $column) !== false) {
          return str_replace($value, str_repeat('*', strlen($value)), $value);
        }
      }
    }
    //FakeData Logic

    if (isset($anonymization_type) && $anonymization_type == 'fake_data') {
      if (function_exists('wp_privacy_anonymize_data')) {
        $bkpforwp_process_email = implode(',', array('email', 'user_email'));
        $bkpforwp_process_url = implode(',', array('url', 'user_url', 'twitter', 'facebook', 'instagram'));
        $bkpforwp_process_ip = implode(',', array('user_ip', 'ip_address'));
        $bkpforwp_process_text = implode(',', array('nickname', 'name', 'address', 'phone', 'mobile', 'city', 'zip', 'pincode', 'user_login', 'postcode', 'state'));

        if (in_array($table, $bkpforwp_process_table)) {

          //For email
          if (stripos($bkpforwp_process_email, $column) !== false) {
            return str_replace($value, wp_privacy_anonymize_data('email', $value), $value);
          }

          if (stripos($bkpforwp_process_url, $column) !== false) {
            return str_replace($value, wp_privacy_anonymize_data('url', $value), $value);
          }

          if (stripos($bkpforwp_process_ip, $column) !== false) {
            return str_replace($value, wp_privacy_anonymize_data('ip', $value), $value);
          }

          if (stripos($bkpforwp_process_text, $column) !== false) {
            return str_replace($value, wp_privacy_anonymize_data('text', $value), $value);
          }

        }

        return $value;

      } else {
        if (in_array($table, $bkpforwp_process_table)) {
          $check_str = implode(',', $bkpforwp_process_cols);
          if (stripos($check_str, $column) !== false) {
            return str_replace($value, str_repeat('*', strlen($value)), $value);
          }
        }
      }

    }

    if (isset($anonymization_type) && $anonymization_type == 'encrypted_data' && !empty($anonymization_pass)) {
      require_once 'class-symmetric-encryption.php';

      if (in_array($table, $bkpforwp_process_table)) {
        $check_str = implode(',', $bkpforwp_process_cols);
        if (stripos($check_str, $column) !== false) {
          $enc_pass = $anonymization_pass;
          $encryption = new WPDBBackupSymmetricEncryption();
          return str_replace($value, '<==>' . $encryption->encrypt($value, $enc_pass, $enc_pass) . '<==>', $value);
        }

      }

    }

  }
  return $value;
}

add_filter('wpdbbkp_sql_query_restore', 'bkpforwp_sql_query_restore', 1);
function bkpforwp_sql_query_restore($sql_query)
{
  $anonymization_type = get_option('bkpforwp_anonymization_type', false);
  $anonymization_pass = get_option('bkpforwp_anonymization_pass', '');
  if (isset($anonymization_type) && $anonymization_type == 'encrypted_data' && !empty($anonymization_pass)) {

    $pattern = '/<==>(.*?)<==>/i';
    return preg_replace_callback($pattern, 'bkpforwp_sql_restore_replace', $sql_query);
  }
  return $sql_query;
}

function bkpforwp_sql_restore_replace($matches)
{
  $anonymization_pass = get_option('bkpforwp_anonymization_pass', '');
  $enc_pass = isset($anonymization_pass) ? $anonymization_pass : false;
  if ($enc_pass) {
    require_once 'class-symmetric-encryption.php';
    $encryption = new WPDBBackupSymmetricEncryption();
    $plaintext  = $encryption->decrypt($matches[0], $enc_pass, $enc_pass);
    // The dump quotes this value with ". Escape the decrypted text the same way
    // the backup writer escapes every other literal before it is spliced back in.
    if ( is_string( $plaintext ) ) {
      return esc_sql( $plaintext );
    }
  }
  return $matches[0];
}

add_action('wpdbbkp_database_backup_options', 'bkpforwp_database_backup_options');
function bkpforwp_database_backup_options()
{
  $settings = get_option('wp_db_backup_options');
  $autobackup_days = isset($settings['autobackup_days']) ? implode(',', $settings['autobackup_days']) : ',';
  $autobackup_time = isset($settings['autobackup_time']) ? $settings['autobackup_time'] : '';
  $autobackup_date = isset($settings['autobackup_date']) ? $settings['autobackup_date'] : '';
  ?>


  <div class="row form-group autobackup_frequency_pro" style="display:none"><label
      class="col-sm-12 autobackup_daily_pro">We will automatically backup at 00:00 AM daily. <b><a
          href="javascript:modify_backup_frequency();">Change Back Frequency Timings</a></b></label></div>
  <div class="row form-group autobackup_frequency_pro" style="display:none"><label
      class="col-sm-12 autobackup_weekly_pro">We will automatically backup every Sunday on weekly basis. <b><a
          href="javascript:modify_backup_frequency();">Change Back Frequency Timings</a></b></label></div>
  <div class="row form-group autobackup_frequency_pro" style="display:none"><label
      class="col-sm-12 autobackup_monthly_pro">We will automatically backup on 1st on Monday on monthly basis. <b><a
          href="javascript:modify_backup_frequency();">Change Back Frequency Timings</a></b></label></div>


  <div class="row form-group autobackup_days database_autobackup" style="display:none">
    <label class="col-sm-3" for="autobackup_days"><?php esc_html_e('Database Backup Days', 'wpdbbkp'); ?></label>
    <div class="col-sm-9">
      <select id="autobackup_days" class="form-control bkpforwp_multiselect"
        name="wp_db_backup_options[autobackup_days][]" multiple>
        <option value="Mon" <?php if (strpos($autobackup_days, 'Mon') !== false) {
          echo 'selected';
        } ?>>
          <?php esc_html_e('Monday', 'wpdbbkp'); ?></option>
        <option value="Tue" <?php if (strpos($autobackup_days, 'Tue') !== false) {
          echo 'selected';
        } ?>>
          <?php esc_html_e('Tuesday', 'wpdbbkp'); ?></option>
        <option value="Wed" <?php if (strpos($autobackup_days, 'Wed') !== false) {
          echo 'selected';
        } ?>>
          <?php esc_html_e('Wednesday', 'wpdbbkp'); ?></option>
        <option value="Thu" <?php if (strpos($autobackup_days, 'Thu') !== false) {
          echo 'selected';
        } ?>>
          <?php esc_html_e('Thursday', 'wpdbbkp'); ?></option>
        <option value="Fri" <?php if (strpos($autobackup_days, 'Fri') !== false) {
          echo 'selected';
        } ?>>
          <?php esc_html_e('Friday', 'wpdbbkp'); ?></option>
        <option value="Sat" <?php if (strpos($autobackup_days, 'Sat') !== false) {
          echo 'selected';
        } ?>>
          <?php esc_html_e('Saturday', 'wpdbbkp'); ?></option>
        <option value="Sun" <?php if (strpos($autobackup_days, 'Sun') !== false) {
          echo 'selected';
        } ?>>
          <?php esc_html_e('Sunday', 'wpdbbkp'); ?></option>
      </select>
    </div>
  </div>
  <div class="row form-group autobackup_date database_autobackup" style="display:none">
    <label class="col-sm-3" for="autobackup_date"><?php esc_html_e('Database Backup Date', 'wpdbbkp'); ?></label>
    <div class="col-sm-9">
      <input type="date" id="autobackup_date" value="<?php echo esc_attr($autobackup_date); ?>"
        class="form-control bkpforwp_multiselect" name="wp_db_backup_options[autobackup_date]">
    </div>
  </div>
  <div class="row form-group autobackup_time database_autobackup" style="display:none">
    <label class="col-sm-3" for="autobackup_time"><?php esc_html_e('Database Backup Time', 'wpdbbkp'); ?></label>
    <div class="col-sm-9">
      <input type="time" id="autobackup_time" value="<?php echo esc_attr($autobackup_time); ?>"
        class="form-control bkpforwp_multiselect" name="wp_db_backup_options[autobackup_time]">
    </div>
  </div>

  <?php
}

add_action('wpdbbkp_full_backup_options', 'bkpforwp_full_backup_options');
function bkpforwp_full_backup_options()
{

  $settings = get_option('wp_db_backup_options');
  $autobackup_days = isset($settings['autobackup_full_days']) ? implode(',', $settings['autobackup_full_days']) : ',';
  $autobackup_time = isset($settings['autobackup_full_time']) ? $settings['autobackup_full_time'] : '';
  $autobackup_date = isset($settings['autobackup_full_date']) ? $settings['autobackup_full_date'] : '';
  $autobackup_date = isset($settings['autobackup_full_date']) ? $settings['autobackup_full_date'] : '';
  $senable_exact_backup_time = get_option('bkpforwp_enable_exact_backup_time', false);
  if ($senable_exact_backup_time) {
    ?>
    <div class="row form-group autobackup_full_days full_autobackup" style="display:none">
      <label class="col-sm-3" for="autobackup_full_days"><?php esc_html_e('Full Backup Days', 'wpdbbkp'); ?></label>
      <div class="col-sm-9">
        <select id="autobackup_full_days" class="form-control bkpforwp_multiselect"
          name="wp_db_backup_options[autobackup_full_days][]" multiple>
          <option value="Mon" <?php if (strpos($autobackup_days, 'Mon') !== false) {
            echo 'selected';
          } ?>>
            <?php esc_html_e('Monday', 'wpdbbkp'); ?></option>
          <option value="Tue" <?php if (strpos($autobackup_days, 'Tue') !== false) {
            echo 'selected';
          } ?>>
            <?php esc_html_e('Tuesday', 'wpdbbkp'); ?></option>
          <option value="Wed" <?php if (strpos($autobackup_days, 'Wed') !== false) {
            echo 'selected';
          } ?>>
            <?php esc_html_e('Wednesday', 'wpdbbkp'); ?></option>
          <option value="Thu" <?php if (strpos($autobackup_days, 'Thu') !== false) {
            echo 'selected';
          } ?>>
            <?php esc_html_e('Thursday', 'wpdbbkp'); ?></option>
          <option value="Fri" <?php if (strpos($autobackup_days, 'Fri') !== false) {
            echo 'selected';
          } ?>>
            <?php esc_html_e('Friday', 'wpdbbkp'); ?></option>
          <option value="Sat" <?php if (strpos($autobackup_days, 'Sat') !== false) {
            echo 'selected';
          } ?>>
            <?php esc_html_e('Saturday', 'wpdbbkp'); ?></option>
          <option value="Sun" <?php if (strpos($autobackup_days, 'Sun') !== false) {
            echo 'selected';
          } ?>>
            <?php esc_html_e('Sunday', 'wpdbbkp'); ?></option>
        </select>
      </div>
    </div>
    <div class="row form-group autobackup_full_date full_autobackup" style="display:none">
      <label class="col-sm-3" for="autobackup_full_date"><?php esc_html_e('Full Backup Date', 'wpdbbkp'); ?></label>
      <div class="col-sm-9">
        <input type="date" id="autobackup_full_date" value="<?php echo esc_attr($autobackup_date); ?>" class="form-control"
          name="wp_db_backup_options[autobackup_full_date]">
      </div>
    </div>
    <div class="row form-group autobackup_full_time full_autobackup" style="display:none">
      <label class="col-sm-3" for="autobackup_full_time"><?php esc_html_e('Full Backup Time', 'wpdbbkp'); ?></label>
      <div class="col-sm-9">
        <input type="time" id="autobackup_full_time" value="<?php echo esc_attr($autobackup_time); ?>" class="form-control"
          name="wp_db_backup_options[autobackup_full_time]">
      </div>
    </div>
    <?php
  }
}

add_filter('wpdbbkp_fullback_cron_condition', 'bkpforwp_fullback_cron_condition');
function bkpforwp_fullback_cron_condition($value)
{
  $options_settings = get_option('wp_db_backup_options', false);

  $senable_exact_backup_time = get_option('bkpforwp_enable_exact_backup_time', false);
  if (!$senable_exact_backup_time) {
    return $value;
  }
  if (wp_doing_cron() && $options_settings && isset($options_settings['enable_autobackups']) && $options_settings['enable_autobackups'] == 1 && isset($options_settings['full_autobackup_frequency'])) {
    if ($options_settings['full_autobackup_frequency'] == 'daily' && isset($options_settings['autobackup_full_time']) && $options_settings['autobackup_full_time']) {
      if ($options_settings['autobackup_full_time'] < gmdate("H:i") || $options_settings['autobackup_full_time'] > gmdate("H:i", strtotime('+30 minutes', gmdate("H:i")))) {
        $value = false;
      }
    }
    if ($options_settings['full_autobackup_frequency'] == 'weekly' && isset($options_settings['autobackup_full_time']) && $options_settings['autobackup_full_time'] && isset($options_settings['autobackup_full_days'])) {
      $current_day = gmdate('M');
      $current_time = gmdate('H:i');
      $allowed_days = $options_settings['autobackup_full_days'];
      if (!in_array($current_day, $allowed_days) || ($options_settings['autobackup_full_time'] < $current_time) || $options_settings['autobackup_full_time'] > gmdate("H:i", strtotime('+30 minutes', $current_time))) {
        $value = false;
      }
    }
    if ($options_settings['full_autobackup_frequency'] == 'monthly' && isset($options_settings['autobackup_full_time']) && $options_settings['autobackup_full_time'] && isset($options_settings['autobackup_full_date'])) {
      $current_date = gmdate('d');
      $current_time = gmdate('H:i');
      $allowed_date = gmdate('d', strtotime($options_settings['autobackup_full_date']));
      if (($allowed_date != $current_date) || ($options_settings['autobackup_full_time'] < $current_time || $options_settings['autobackup_full_time'] > gmdate("H:i", strtotime('+30 minutes', $current_time)))) {
        $value = false;
      }
    }
  }
  return $value;
}

add_filter('wpdbbkp_dbback_cron_condition', 'bkpforwp_dbback_cron_condition');
function bkpforwp_dbback_cron_condition($value)
{
  $options_settings = get_option('wp_db_backup_options', false);
  if (wp_doing_cron() && $options_settings && isset($options_settings['enable_autobackups']) && $options_settings['enable_autobackups'] == 1 && isset($options_settings['autobackup_frequency'])) {
    if ($options_settings['autobackup_frequency'] == 'daily' && isset($options_settings['autobackup_time'])) {
      if ($options_settings['autobackup_time'] < gmdate("H:i") || $options_settings['autobackup_time'] > gmdate("H:i", strtotime('+30 minutes', gmdate("H:i")))) {
        $value = false;
      }
    }
    if ($options_settings['autobackup_frequency'] == 'weekly' && isset($options_settings['autobackup_time']) && isset($options_settings['autobackup_days'])) {
      $current_day = gmdate('M');
      $current_time = gmdate('H:i');
      $allowed_days = $options_settings['autobackup_days'];
      if (!in_array($current_day, $allowed_days) || ($options_settings['autobackup_time'] < $current_time || $options_settings['autobackup_time'] > gmdate("H:i", strtotime('+30 minutes', $current_time)))) {
        $value = false;
      }
    }
    if ($options_settings['autobackup_frequency'] == 'monthly' && isset($options_settings['autobackup_time']) && isset($options_settings['autobackup_date'])) {
      $current_date = gmdate('d');
      $current_time = gmdate('H:i');
      $allowed_date = gmdate('d', strtotime($options_settings['autobackup_date']));
      if (($allowed_date != $current_date) || ($options_settings['autobackup_time'] < $current_time || $options_settings['autobackup_time'] > gmdate("H:i", strtotime('+30 minutes', $current_time)))) {
        $value = false;
      }
    }
  }
  return $value;
}

add_filter('wpdbbkp_dbback_cron_frequency', 'bkpforwp_dbback_cron_frequency');

function bkpforwp_dbback_cron_frequency($value)
{
  if (wp_doing_cron()) {
    $options = get_option('wp_db_backup_options');
    if (isset($options['autobackup_full_time']) && !empty($options['autobackup_full_time'])) {
      $value = 'thirty_minutes';
    }
  }
  return $value;
}

/**
 * Protect temp directory from PHP execution.
 *
 * @param string $temp_dir Path to temp directory.
 */
function wpdbbkp_protect_temp_directory( $temp_dir ) {
	$htaccess_file = trailingslashit( $temp_dir ) . '.htaccess';

	if ( file_exists( $htaccess_file ) ) {
		return;
	}

	$htaccess_content = "# Disable PHP execution and public access\n";
	$htaccess_content .= "<IfModule mod_php5.c>\n";
	$htaccess_content .= "    php_flag engine off\n";
	$htaccess_content .= "</IfModule>\n";
	$htaccess_content .= "<IfModule mod_php7.c>\n";
	$htaccess_content .= "    php_flag engine off\n";
	$htaccess_content .= "</IfModule>\n";
	$htaccess_content .= "<IfModule mod_php8.c>\n";
	$htaccess_content .= "    php_flag engine off\n";
	$htaccess_content .= "</IfModule>\n";
	$htaccess_content .= "<FilesMatch \"\\.(?i:php|phtml|php3|php4|php5|php7|phps|cgi|pl|exe)$\">\n";
	$htaccess_content .= "    <IfModule mod_authz_core.c>\n";
	$htaccess_content .= "        Require all denied\n";
	$htaccess_content .= "    </IfModule>\n";
	$htaccess_content .= "    <IfModule !mod_authz_core.c>\n";
	$htaccess_content .= "        Order allow,deny\n";
	$htaccess_content .= "        Deny from all\n";
	$htaccess_content .= "    </IfModule>\n";
	$htaccess_content .= "</FilesMatch>\n";

	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Creating .htaccess for security.
	file_put_contents( $htaccess_file, $htaccess_content );
}

/**
 * Apache deny rules for the backup folder. The folder path stays under uploads.
 *
 * @return string
 */
function wpdbbkp_backup_htaccess_rules() {
	return "# Disable public access to this folder\n<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n    Deny from all\n</IfModule>\n";
}

/**
 * IIS deny rules for the same backup folder.
 *
 * @return string
 */
function wpdbbkp_backup_web_config_rules() {
	return "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<configuration>\n\t<system.webServer>\n\t\t<security>\n\t\t\t<authorization>\n\t\t\t\t<remove users=\"*\" roles=\"\" verbs=\"\" />\n\t\t\t\t<add accessType=\"Deny\" users=\"*\" />\n\t\t\t</authorization>\n\t\t</security>\n\t</system.webServer>\n</configuration>\n";
}

/**
 * Deny direct web access inside the existing backup directory.
 *
 * Writes Apache and IIS deny files and removes the fixed-name FTP debug log.
 * Backup archives stay in this directory.
 *
 * @param string $dir Backup directory.
 */
function wpdbbkp_deny_public_backup_access( $dir ) {
	if ( ! is_string( $dir ) || '' === $dir ) {
		return;
	}
	if ( ! wp_mkdir_p( $dir ) ) {
		return;
	}

	$dir        = trailingslashit( $dir );
	$htaccess   = $dir . '.htaccess';
	$web_config = $dir . 'web.config';
	$debug_log  = $dir . 'ftp-debug.log';
	$htaccess_body = '';

	if ( file_exists( $htaccess ) ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$htaccess_body = (string) file_get_contents( $htaccess );
	}

	if ( false === strpos( $htaccess_body, 'Require all denied' ) ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		file_put_contents( $htaccess, wpdbbkp_backup_htaccess_rules() );
	}
	if ( ! file_exists( $web_config ) ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		file_put_contents( $web_config, wpdbbkp_backup_web_config_rules() );
	}
	if ( file_exists( $debug_log ) ) {
		wp_delete_file( $debug_log );
	}
}

/**
 * Function to force the new .htaccess file to fix the backup folder protection
 */
function wpdbbkp_fix_htaccess_on_update() {
	static $wpdbbkp_htaccess_fix = false;

	if ( $wpdbbkp_htaccess_fix || ! version_compare( WPDB_VERSION, '7.4', '>=' ) ) {
		return;
	}
	$wpdbbkp_htaccess_fix = true;

	$path_info     = wp_upload_dir();
	$backup_folder = $path_info['basedir'] . '/' . WPDB_BACKUPS_DIR;
	wpdbbkp_deny_public_backup_access( $backup_folder );
	wpdbbkp_deny_public_backup_access( $backup_folder . '/log' );

	if ( ! get_option( 'wpdbbkp_htaccess_fix', false ) ) {
		update_option( 'wpdbbkp_htaccess_fix', time(), false );
	}
}

add_action('admin_init', 'wpdbbkp_fix_htaccess_on_update');

/**
 * Map one stored backup value back to wp-content/uploads.
 *
 * @param mixed  $value      Stored value.
 * @param string $key        Field name.
 * @param string $public_dir Filesystem backup directory.
 * @param string $public_url Public URL of that directory.
 * @param bool   $repair_names Restore filename-only URL fields.
 * @return mixed
 */
function wpdbbkp_restore_backup_value( $value, $key, $public_dir, $public_url, $repair_names ) {
	if ( ! is_string( $value ) || '' === $value ) {
		return $value;
	}

	$norm    = str_replace( '\\', '/', $value );
	$url_key = ( 'url' === $key || 'log_url' === $key );

	if ( preg_match( '#^(?:[A-Za-z]:)?/.*/wpdbbkp-backups(/.*)?$#i', $norm, $match ) ) {
		$rest = isset( $match[1] ) ? $match[1] : '';
		$base = $url_key ? $public_url : $public_dir;
		return rtrim( str_replace( '\\', '/', $base ), '/' ) . $rest;
	}

	if ( $repair_names && $url_key && false === strpos( $norm, '://' ) && false === strpos( $norm, '/' ) ) {
		$prefix = ( 'log_url' === $key ) ? '/log/' : '/';
		return rtrim( str_replace( '\\', '/', $public_url ), '/' ) . $prefix . $norm;
	}

	return $value;
}

/**
 * @param mixed  $data         Backup record tree.
 * @param string $public_dir   Filesystem backup directory.
 * @param string $public_url   Public URL of that directory.
 * @param bool   $repair_names Restore filename-only URL fields.
 * @return mixed
 */
function wpdbbkp_restore_backup_tree( $data, $public_dir, $public_url, $repair_names ) {
	if ( ! is_array( $data ) ) {
		return $data;
	}
	foreach ( $data as $key => $value ) {
		if ( is_array( $value ) ) {
			$data[ $key ] = wpdbbkp_restore_backup_tree( $value, $public_dir, $public_url, $repair_names );
		} else {
			$data[ $key ] = wpdbbkp_restore_backup_value( $value, (string) $key, $public_dir, $public_url, $repair_names );
		}
	}
	return $data;
}

/**
 * Whether a stored value still points at the temporary wpdbbkp-backups directory.
 *
 * @param mixed $data Option value.
 * @return bool
 */
function wpdbbkp_record_uses_private_dir( $data ) {
	if ( is_string( $data ) ) {
		return false !== stripos( str_replace( '\\', '/', $data ), '/wpdbbkp-backups' );
	}
	if ( ! is_array( $data ) ) {
		return false;
	}
	foreach ( $data as $value ) {
		if ( wpdbbkp_record_uses_private_dir( $value ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Put backup records back on the uploads backup directory after the rejected move.
 */
function wpdbbkp_restore_moved_backup_records() {
	if ( get_option( 'wpdbbkp_backup_dir_checked', false ) ) {
		return;
	}

	$private_option = get_option( 'wpdbbkp_private_backup_dir', '' );
	$backups        = get_option( 'wp_db_backup_backups', array() );
	$dirty          = ( is_string( $private_option ) && '' !== $private_option ) || wpdbbkp_record_uses_private_dir( $backups );

	if ( $dirty && is_array( $backups ) ) {
		$path_info  = wp_upload_dir();
		$folder     = defined( 'WPDB_BACKUPS_DIR' ) ? WPDB_BACKUPS_DIR : 'db-backup';
		$public_dir = rtrim( str_replace( '\\', '/', $path_info['basedir'] ), '/' ) . '/' . $folder;
		$public_url = rtrim( str_replace( '\\', '/', $path_info['baseurl'] ), '/' ) . '/' . $folder;
		$restored   = wpdbbkp_restore_backup_tree( $backups, $public_dir, $public_url, true );
		update_option( 'wp_db_backup_backups', $restored, false );
	}

	delete_option( 'wpdbbkp_private_backup_dir' );
	delete_option( 'wpdbbkp_private_storage_ready' );
	update_option( 'wpdbbkp_backup_dir_checked', time(), false );
}

add_action( 'plugins_loaded', 'wpdbbkp_restore_moved_backup_records', 20 );