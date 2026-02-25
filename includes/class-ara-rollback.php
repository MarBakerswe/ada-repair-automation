<?php
/**
 * Rollback — creates ZIP snapshots and restores files to pre-apply state.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class ARA_Rollback {

    private $run_id;

    public function __construct( $run_id ) {
        $this->run_id = $run_id;
    }

    /**
     * Create a snapshot ZIP of all files about to be changed.
     *
     * @param  array $diffs Array of diff arrays from Patch_Engine::preview().
     * @return true|WP_Error
     */
    public function create_snapshot( $diffs ) {
        if ( ! class_exists( 'ZipArchive' ) ) {
            return new WP_Error( 'no_zip', __( 'ZipArchive extension is required for rollback support.', 'ada-repair' ) );
        }

        $run_dir = ARA_Child_Theme::get_run_dir( $this->run_id );
        if ( is_wp_error( $run_dir ) ) {
            return $run_dir;
        }

        $child_dir = ARA_Child_Theme::get_child_theme_dir();
        if ( is_wp_error( $child_dir ) ) {
            return $child_dir;
        }

        $zip_path = $run_dir . '/rollback.zip';
        $zip      = new ZipArchive();

        if ( true !== $zip->open( $zip_path, ZipArchive::CREATE | ZipArchive::OVERWRITE ) ) {
            return new WP_Error( 'zip_create', __( 'Could not create rollback ZIP.', 'ada-repair' ) );
        }

        // Snapshot the current state of each file that will be modified.
        $manifest = array(
            'created_at' => current_time( 'mysql' ),
            'run_id'     => $this->run_id,
            'files'      => array(),
        );

        foreach ( $diffs as $diff ) {
            $abs_path = trailingslashit( $child_dir ) . $diff['file'];
            if ( file_exists( $abs_path ) ) {
                $zip->addFile( $abs_path, $diff['file'] );
                $manifest['files'][] = array(
                    'file'   => $diff['file'],
                    'status' => 'existed',
                );
            } else {
                // File doesn't exist yet — on rollback, we delete it.
                $manifest['files'][] = array(
                    'file'   => $diff['file'],
                    'status' => 'new',
                );
            }
        }

        // Also snapshot functions.php if it exists (loader block).
        $functions = trailingslashit( $child_dir ) . 'functions.php';
        if ( file_exists( $functions ) ) {
            $zip->addFile( $functions, 'functions.php' );
            $manifest['has_functions_php'] = true;
        }

        $zip->addFromString( 'manifest.json', wp_json_encode( $manifest, JSON_PRETTY_PRINT ) );
        $zip->close();

        // Store manifest in post meta too.
        update_post_meta( $this->run_id, '_ara_rollback_manifest', $manifest );

        return true;
    }

    /**
     * Restore from rollback ZIP.
     *
     * @return array|WP_Error
     */
    public function restore() {
        if ( ! class_exists( 'ZipArchive' ) ) {
            return new WP_Error( 'no_zip', __( 'ZipArchive extension is required.', 'ada-repair' ) );
        }

        $run_dir = ARA_Child_Theme::get_run_dir( $this->run_id );
        if ( is_wp_error( $run_dir ) ) {
            return $run_dir;
        }

        $zip_path = $run_dir . '/rollback.zip';
        if ( ! file_exists( $zip_path ) ) {
            return new WP_Error( 'no_snapshot', __( 'No rollback snapshot found for this run.', 'ada-repair' ) );
        }

        $child_dir = ARA_Child_Theme::get_child_theme_dir();
        if ( is_wp_error( $child_dir ) ) {
            return $child_dir;
        }

        $zip = new ZipArchive();
        if ( true !== $zip->open( $zip_path ) ) {
            return new WP_Error( 'zip_open', __( 'Could not open rollback ZIP.', 'ada-repair' ) );
        }

        // Read manifest.
        $manifest_json = $zip->getFromName( 'manifest.json' );
        $manifest      = json_decode( $manifest_json, true );

        $restored = array();

        if ( ! empty( $manifest['files'] ) ) {
            foreach ( $manifest['files'] as $entry ) {
                // Directory traversal protection: reject paths with .. or absolute paths.
                if ( strpos( $entry['file'], '..' ) !== false || path_is_absolute( $entry['file'] ) ) {
                    continue;
                }

                $target = trailingslashit( $child_dir ) . $entry['file'];

                // Ensure the resolved path is within the child theme directory.
                $real_child = wp_normalize_path( realpath( $child_dir ) );
                $real_target_dir = wp_normalize_path( dirname( $target ) );
                if ( strpos( $real_target_dir, $real_child ) !== 0 ) {
                    continue;
                }

                if ( 'existed' === $entry['status'] ) {
                    // Restore original content.
                    $content = $zip->getFromName( $entry['file'] );
                    if ( false !== $content ) {
                        ARA_Child_Theme::write_file( $target, $content );
                        $restored[] = $entry['file'];
                    }
                } elseif ( 'new' === $entry['status'] ) {
                    // File was created by apply — delete it.
                    if ( file_exists( $target ) ) {
                        wp_delete_file( $target );
                        $restored[] = $entry['file'] . ' (deleted)';
                    }
                }
            }
        }

        // Restore functions.php if it was snapshotted.
        if ( ! empty( $manifest['has_functions_php'] ) ) {
            $func_content = $zip->getFromName( 'functions.php' );
            if ( false !== $func_content ) {
                ARA_Child_Theme::write_file( trailingslashit( $child_dir ) . 'functions.php', $func_content );
                $restored[] = 'functions.php';
            }
        }

        $zip->close();

        // Update status.
        update_post_meta( $this->run_id, '_ara_status', 'rolled_back' );
        update_post_meta( $this->run_id, '_ara_rolled_back_at', current_time( 'mysql' ) );

        return array(
            'files'   => $restored,
            'message' => sprintf(
                /* translators: %d: count of restored files */
                __( 'Rolled back %d files to their pre-apply state.', 'ada-repair' ),
                count( $restored )
            ),
        );
    }

    /**
     * Check if a rollback snapshot exists for this run.
     */
    public function has_snapshot() {
        $run_dir = ARA_Child_Theme::get_run_dir( $this->run_id );
        if ( is_wp_error( $run_dir ) ) {
            return false;
        }
        return file_exists( $run_dir . '/rollback.zip' );
    }
}
