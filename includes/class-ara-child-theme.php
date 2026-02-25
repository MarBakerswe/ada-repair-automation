<?php
/**
 * Child Theme — ensures active child theme has the /ada-repair/ directory
 * and safe file-loading infrastructure.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class ARA_Child_Theme {

    /**
     * Return the absolute path to the active child theme.
     * Returns WP_Error if no child theme is active.
     */
    public static function get_child_theme_dir() {
        $theme = wp_get_theme();

        if ( ! $theme->parent() ) {
            return new WP_Error( 'no_child_theme', __(
                'A child theme must be active. ADA Repair Automation only writes to child themes.',
                'ada-repair'
            ) );
        }

        return get_stylesheet_directory();
    }

    /**
     * Return the path to the /ada-repair/ folder in the child theme.
     */
    public static function get_repair_dir() {
        $dir = self::get_child_theme_dir();
        if ( is_wp_error( $dir ) ) {
            return $dir;
        }
        return trailingslashit( $dir ) . 'ada-repair';
    }

    /**
     * Create the repair directory structure if it doesn't exist.
     */
    public static function ensure_repair_dir() {
        $repair_dir = self::get_repair_dir();
        if ( is_wp_error( $repair_dir ) ) {
            return $repair_dir;
        }

        $dirs = array(
            $repair_dir,
            $repair_dir . '/runs',
        );

        foreach ( $dirs as $d ) {
            if ( ! is_dir( $d ) ) {
                wp_mkdir_p( $d );
            }
        }

        // Protective index.php.
        $index = $repair_dir . '/index.php';
        if ( ! file_exists( $index ) ) {
            self::write_file( $index, "<?php\n// Silence is golden.\n" );
        }

        return $repair_dir;
    }

    /**
     * Get or create the run-specific directory.
     */
    public static function get_run_dir( $run_id ) {
        $repair_dir = self::ensure_repair_dir();
        if ( is_wp_error( $repair_dir ) ) {
            return $repair_dir;
        }

        $run_dir = $repair_dir . '/runs/run-' . absint( $run_id );
        if ( ! is_dir( $run_dir ) ) {
            wp_mkdir_p( $run_dir );
            wp_mkdir_p( $run_dir . '/diffs' );
        }

        return $run_dir;
    }

    /**
     * Ensure the child theme's functions.php loads our repair files.
     */
    public static function ensure_loader() {
        $child_dir = self::get_child_theme_dir();
        if ( is_wp_error( $child_dir ) ) {
            return $child_dir;
        }

        $functions_path = trailingslashit( $child_dir ) . 'functions.php';
        $marker_start   = '// BEGIN ADA Repair Automation';
        $marker_end     = '// END ADA Repair Automation';

        $loader_code = <<<'PHP'

// BEGIN ADA Repair Automation
// v3.1 — Organized file structure: style-overrides.css, aria-enhancements.js, template-overrides.php
if ( file_exists( get_stylesheet_directory() . '/ada-repair/template-overrides.php' ) ) {
    require_once get_stylesheet_directory() . '/ada-repair/template-overrides.php';
}
add_action( 'wp_enqueue_scripts', function() {
    $base = get_stylesheet_directory_uri() . '/ada-repair';
    $dir  = get_stylesheet_directory() . '/ada-repair';
    // v3.1 file names.
    if ( file_exists( $dir . '/style-overrides.css' ) ) {
        wp_enqueue_style( 'ada-repair-overrides', $base . '/style-overrides.css', array(), filemtime( $dir . '/style-overrides.css' ) );
    }
    if ( file_exists( $dir . '/aria-enhancements.js' ) ) {
        wp_enqueue_script( 'ada-repair-aria', $base . '/aria-enhancements.js', array(), filemtime( $dir . '/aria-enhancements.js' ), true );
    }
    // Legacy file names (backward compatibility).
    if ( file_exists( $dir . '/accessibility-fixes.css' ) ) {
        wp_enqueue_style( 'ada-repair-fixes', $base . '/accessibility-fixes.css', array(), filemtime( $dir . '/accessibility-fixes.css' ) );
    }
    if ( file_exists( $dir . '/accessibility-fixes.js' ) ) {
        wp_enqueue_script( 'ada-repair-fixes', $base . '/accessibility-fixes.js', array(), filemtime( $dir . '/accessibility-fixes.js' ), true );
    }
}, 999 );
// END ADA Repair Automation
PHP;

        if ( file_exists( $functions_path ) ) {
            $current = file_get_contents( $functions_path ); // phpcs:ignore
            if ( strpos( $current, $marker_start ) !== false ) {
                // Already installed — update it.
                $pattern = '/' . preg_quote( $marker_start, '/' ) . '.*?' . preg_quote( $marker_end, '/' ) . '/s';
                $updated = preg_replace( $pattern, trim( $loader_code ), $current );
                return self::write_file( $functions_path, $updated );
            }
            // Append.
            return self::write_file( $functions_path, $current . "\n" . $loader_code );
        }

        // Create functions.php.
        return self::write_file( $functions_path, "<?php\n" . $loader_code . "\n" );
    }

    /**
     * Remove the loader block from functions.php.
     */
    public static function remove_loader() {
        $child_dir = self::get_child_theme_dir();
        if ( is_wp_error( $child_dir ) ) {
            return $child_dir;
        }

        $functions_path = trailingslashit( $child_dir ) . 'functions.php';
        if ( ! file_exists( $functions_path ) ) {
            return true;
        }

        $current      = file_get_contents( $functions_path ); // phpcs:ignore
        $marker_start = '// BEGIN ADA Repair Automation';
        $marker_end   = '// END ADA Repair Automation';

        if ( strpos( $current, $marker_start ) === false ) {
            return true;
        }

        $pattern = '/\n?' . preg_quote( $marker_start, '/' ) . '.*?' . preg_quote( $marker_end, '/' ) . '\n?/s';
        $updated = preg_replace( $pattern, '', $current );
        return self::write_file( $functions_path, $updated );
    }

    /**
     * Write content to a file using WP_Filesystem.
     */
    public static function write_file( $path, $content ) {
        global $wp_filesystem;

        if ( ! function_exists( 'WP_Filesystem' ) ) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }

        WP_Filesystem();

        if ( ! $wp_filesystem ) {
            return new WP_Error( 'filesystem', __( 'Could not initialize WP_Filesystem.', 'ada-repair' ) );
        }

        $dir = dirname( $path );
        if ( ! $wp_filesystem->is_dir( $dir ) ) {
            wp_mkdir_p( $dir );
        }

        $result = $wp_filesystem->put_contents( $path, $content, FS_CHMOD_FILE );
        if ( ! $result ) {
            return new WP_Error( 'write_fail', sprintf(
                /* translators: %s: file path */
                __( 'Failed to write file: %s', 'ada-repair' ),
                $path
            ) );
        }

        return true;
    }

    /**
     * Generate a child theme scaffold from the active parent theme.
     *
     * Creates: style.css, functions.php, screenshot placeholder.
     *
     * @return array|WP_Error
     */
    public static function generate_child_theme_scaffold() {
        $theme = wp_get_theme();

        // If already a child theme, nothing to do.
        if ( $theme->parent() ) {
            return new WP_Error( 'already_child', __( 'A child theme is already active.', 'ada-repair' ) );
        }

        $parent_slug = $theme->get_stylesheet();
        $parent_name = $theme->get( 'Name' );
        $child_slug  = $parent_slug . '-child';
        $child_dir   = WP_CONTENT_DIR . '/themes/' . $child_slug;

        // Don't overwrite an existing child theme.
        if ( is_dir( $child_dir ) ) {
            return new WP_Error( 'exists', sprintf(
                __( 'Child theme directory already exists: %s. Activate it from Appearance → Themes.', 'ada-repair' ),
                $child_slug
            ) );
        }

        wp_mkdir_p( $child_dir );

        // style.css
        $style = <<<CSS
/*
 Theme Name:   {$parent_name} Child
 Theme URI:    https://example.com/{$child_slug}
 Description:  Auto-generated child theme for {$parent_name}, created by ADA Repair Automation.
 Author:       ADA Repair Automation
 Template:     {$parent_slug}
 Version:      1.0.0
 Text Domain:  {$child_slug}
*/
CSS;

        $result = self::write_file( $child_dir . '/style.css', $style );
        if ( is_wp_error( $result ) ) {
            return $result;
        }

        // functions.php
        $functions = <<<'PHP'
<?php
/**
 * Child theme functions — enqueue parent styles.
 */

add_action( 'wp_enqueue_scripts', function() {
    wp_enqueue_style( 'parent-style', get_template_directory_uri() . '/style.css' );
    wp_enqueue_style( 'child-style', get_stylesheet_uri(), array( 'parent-style' ) );
}, 10 );
PHP;

        $result = self::write_file( $child_dir . '/functions.php', $functions );
        if ( is_wp_error( $result ) ) {
            return $result;
        }

        // index.php placeholder.
        self::write_file( $child_dir . '/index.php', "<?php\n// Silence is golden.\n" );

        return array(
            'message' => sprintf(
                /* translators: %s: child theme name */
                __( 'Child theme "%s" has been created. Go to Appearance → Themes to activate it, then return here.', 'ada-repair' ),
                $parent_name . ' Child'
            ),
            'path' => $child_dir,
            'slug' => $child_slug,
        );
    }

    /**
     * Test write access to the child theme directory.
     *
     * @return array Test result with status and details.
     */
    public static function test_write_access() {
        $theme = wp_get_theme();

        if ( ! $theme->parent() ) {
            return array(
                'success' => false,
                'message' => __( 'No child theme active. Cannot test write access.', 'ada-repair' ),
            );
        }

        $child_dir = get_stylesheet_directory();

        // Check directory is writable.
        if ( ! is_writable( $child_dir ) ) {
            return array(
                'success' => false,
                'message' => sprintf(
                    __( 'Child theme directory is not writable: %s', 'ada-repair' ),
                    $child_dir
                ),
            );
        }

        // Try to create and delete a test file.
        $analyzer = new ARA_Context_Analyzer();
        $can_write = $analyzer->test_file_creation( $child_dir );

        if ( $can_write ) {
            return array(
                'success' => true,
                'message' => __( 'Write access confirmed — files can be created in the child theme directory.', 'ada-repair' ),
            );
        }

        return array(
            'success' => false,
            'message' => __( 'Write test failed. WP_Filesystem could not create a test file.', 'ada-repair' ),
        );
    }
}
