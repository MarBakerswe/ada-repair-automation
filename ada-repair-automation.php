<?php
/**
 * Plugin Name: ADA Repair Automation
 * Plugin URI:  https://example.com/ada-repair-automation
 * Description: Imports accessibility audit findings and generates AI-driven, child-theme-only remediation patches with rollback support.
 * Version:     3.1.0
 * Author:      Accessibility Team
 * Author URI:  https://example.com
 * License:     GPL-2.0+
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: ada-repair
 * Requires at least: 6.0
 * Requires PHP: 7.4
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'ARA_VERSION', '3.2.0' );
define( 'ARA_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'ARA_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'ARA_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

/* ── Core Includes ─────────────────────────────────────────────── */
require_once ARA_PLUGIN_DIR . 'includes/class-ara-security.php';
require_once ARA_PLUGIN_DIR . 'includes/class-ara-importer.php';
require_once ARA_PLUGIN_DIR . 'includes/class-ara-ai.php';
require_once ARA_PLUGIN_DIR . 'includes/class-ara-fix-plan.php';
require_once ARA_PLUGIN_DIR . 'includes/class-ara-child-theme.php';
require_once ARA_PLUGIN_DIR . 'includes/class-ara-patch-engine.php';
require_once ARA_PLUGIN_DIR . 'includes/class-ara-rollback.php';
require_once ARA_PLUGIN_DIR . 'includes/class-ara-report.php';
require_once ARA_PLUGIN_DIR . 'includes/class-ara-context-analyzer.php';
require_once ARA_PLUGIN_DIR . 'includes/class-ara-pattern-engine.php';

/* ── Main Class ────────────────────────────────────────────────── */
final class ADA_Repair_Automation {

    private static $instance = null;

    public static function get_instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        $this->init_hooks();
    }

    /* ── Hooks ──────────────────────────────────────────────────── */
    private function init_hooks() {
        register_activation_hook( __FILE__, array( $this, 'activate' ) );
        register_deactivation_hook( __FILE__, array( $this, 'deactivate' ) );

        add_action( 'init', array( $this, 'register_post_type' ) );
        add_action( 'admin_menu', array( $this, 'add_admin_menu' ) );
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );

        // AJAX.
        add_action( 'wp_ajax_ara_import_report', array( $this, 'ajax_import_report' ) );
        add_action( 'wp_ajax_ara_generate_plan', array( $this, 'ajax_generate_plan' ) );
        add_action( 'wp_ajax_ara_apply_fixes', array( $this, 'ajax_apply_fixes' ) );
        add_action( 'wp_ajax_ara_rollback', array( $this, 'ajax_rollback' ) );
        add_action( 'wp_ajax_ara_test_api_key', array( $this, 'ajax_test_api_key' ) );
        add_action( 'wp_ajax_ara_delete_run', array( $this, 'ajax_delete_run' ) );
        add_action( 'wp_ajax_ara_analyze_context', array( $this, 'ajax_analyze_context' ) );
        add_action( 'wp_ajax_ara_run_site_analysis', array( $this, 'ajax_run_site_analysis' ) );
        add_action( 'wp_ajax_ara_test_write', array( $this, 'ajax_test_write' ) );
        add_action( 'wp_ajax_ara_generate_scaffold', array( $this, 'ajax_generate_scaffold' ) );
        add_action( 'wp_ajax_ara_analyze_patterns', array( $this, 'ajax_analyze_patterns' ) );
        add_action( 'wp_ajax_ara_pattern_decision', array( $this, 'ajax_pattern_decision' ) );
        add_action( 'wp_ajax_ara_bulk_pattern_decision', array( $this, 'ajax_bulk_pattern_decision' ) );

        // REST API for direct report submission from the desktop app.
        add_action( 'rest_api_init', array( $this, 'register_rest_routes' ) );
    }

    /* ── Activation / Deactivation ─────────────────────────────── */
    public function activate() {
        $this->register_post_type();
        flush_rewrite_rules();

        if ( false === get_option( 'ara_confidence_threshold' ) ) {
            update_option( 'ara_confidence_threshold', 0.70 );
        }
        if ( false === get_option( 'ara_safe_mode' ) ) {
            update_option( 'ara_safe_mode', '1' );
        }
        if ( false === get_option( 'ara_apply_mode' ) ) {
            update_option( 'ara_apply_mode', 'preview' );
        }
    }

    public function deactivate() {
        flush_rewrite_rules();
    }

    /* ── CPT ───────────────────────────────────────────────────── */
    public function register_post_type() {
        register_post_type( 'ada_audit_run', array(
            'labels'       => array(
                'name'          => __( 'Audit Runs', 'ada-repair' ),
                'singular_name' => __( 'Audit Run', 'ada-repair' ),
            ),
            'public'          => false,
            'show_ui'         => false,
            'show_in_menu'    => false,
            'supports'        => array( 'title' ),
            'capability_type' => 'post',
            'map_meta_cap'    => true,
        ) );
    }

    /* ── Admin Menu ────────────────────────────────────────────── */
    public function add_admin_menu() {
        add_menu_page(
            __( 'ADA Repair Automation', 'ada-repair' ),
            __( 'ADA Repair', 'ada-repair' ),
            'manage_options',
            'ara-dashboard',
            array( $this, 'render_admin' ),
            'dashicons-universal-access-alt',
            31
        );

        // Wizard (first submenu replaces auto-generated duplicate).
        add_submenu_page(
            'ara-dashboard',
            __( 'Dashboard', 'ada-repair' ),
            __( 'Dashboard', 'ada-repair' ),
            'manage_options',
            'ara-dashboard',
            array( $this, 'render_admin' )
        );

        // Supporting pages (moved from secondary nav).
        add_submenu_page(
            'ara-dashboard',
            __( 'Findings', 'ada-repair' ),
            __( 'Findings', 'ada-repair' ),
            'manage_options',
            'ara-findings',
            array( $this, 'render_admin' )
        );

        add_submenu_page(
            'ara-dashboard',
            __( 'Site Context', 'ada-repair' ),
            __( 'Site Context', 'ada-repair' ),
            'manage_options',
            'ara-context',
            array( $this, 'render_admin' )
        );

        add_submenu_page(
            'ara-dashboard',
            __( 'History & Rollback', 'ada-repair' ),
            __( 'History & Rollback', 'ada-repair' ),
            'manage_options',
            'ara-history',
            array( $this, 'render_admin' )
        );

        add_submenu_page(
            'ara-dashboard',
            __( 'Settings', 'ada-repair' ),
            __( 'Settings', 'ada-repair' ),
            'manage_options',
            'ara-settings',
            array( $this, 'render_admin' )
        );
    }

    /* ── Assets ────────────────────────────────────────────────── */
    public function enqueue_assets( $hook ) {
        // Load on all ADA Repair pages (toplevel + submenus).
        $page = isset( $_GET['page'] ) ? sanitize_key( $_GET['page'] ) : ''; // phpcs:ignore
        if ( strpos( $page, 'ara-' ) !== 0 ) {
            return;
        }

        wp_enqueue_style( 'ara-admin', ARA_PLUGIN_URL . 'assets/css/admin.css', array(), ARA_VERSION );
        wp_enqueue_script( 'ara-admin', ARA_PLUGIN_URL . 'assets/js/admin.js', array( 'jquery' ), ARA_VERSION, true );

        wp_localize_script( 'ara-admin', 'araData', array(
            'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
            'nonce'    => wp_create_nonce( 'ara_nonce' ),
            'hasKey'   => ARA_Security::has_api_key(),
            'strings'  => array(
                'importing'    => __( 'Importing report…', 'ada-repair' ),
                'generating'   => __( 'Generating fix plan (this may take a minute)…', 'ada-repair' ),
                'applying'     => __( 'Applying fixes to child theme…', 'ada-repair' ),
                'rollingBack'  => __( 'Rolling back…', 'ada-repair' ),
                'success'      => __( 'Done!', 'ada-repair' ),
                'error'        => __( 'An error occurred. Please try again.', 'ada-repair' ),
                'confirmApply' => __( 'Apply these fixes to the child theme? This will create or modify files.', 'ada-repair' ),
                'confirmRollback' => __( 'Restore all files to their state before this run?', 'ada-repair' ),
                'noApiKey'     => __( 'An API key is required for fix generation. Please configure it in Settings.', 'ada-repair' ),
                'analyzing'    => __( 'Analyzing site context…', 'ada-repair' ),
                'testingWrite' => __( 'Testing write access…', 'ada-repair' ),
                'scaffolding'  => __( 'Generating child theme scaffold…', 'ada-repair' ),
                'analyzingPatterns' => __( 'Analyzing patterns…', 'ada-repair' ),
                'analyzingSite'     => __( 'Running deep site analysis — scanning theme, plugins, page builder, documentation…', 'ada-repair' ),
            ),
        ) );
    }

    /* ── Render Admin (single-page, tab-based) ─────────────────── */
    public function render_admin() {
        ARA_Security::check_admin();
        // Map submenu page slugs to tab names.
        $page = isset( $_GET['page'] ) ? sanitize_key( $_GET['page'] ) : 'ara-dashboard'; // phpcs:ignore
        $tab_map = array(
            'ara-findings' => 'findings',
            'ara-context'  => 'context',
            'ara-history'  => 'history',
            'ara-settings' => 'settings',
        );
        if ( isset( $tab_map[ $page ] ) && ! isset( $_GET['tab'] ) ) {
            $_GET['tab'] = $tab_map[ $page ];
        }
        include ARA_PLUGIN_DIR . 'admin/page-main.php';
    }

    /* ══════════════════════════════════════════════════════════════
       AJAX HANDLERS
       ══════════════════════════════════════════════════════════════ */

    /** Import report.json ------------------------------------------------- */
    public function ajax_import_report() {
        ARA_Security::verify_ajax();

        if ( empty( $_FILES['report_file'] ) ) {
            wp_send_json_error( array( 'message' => __( 'No file uploaded.', 'ada-repair' ) ) );
        }

        $file = $_FILES['report_file'];

        // Validate file upload error code.
        if ( ! isset( $file['error'] ) || UPLOAD_ERR_OK !== (int) $file['error'] ) {
            wp_send_json_error( array( 'message' => __( 'File upload error.', 'ada-repair' ) ) );
        }

        // Enforce file size limit (5 MB).
        $max_size = 5 * 1024 * 1024;
        if ( ! isset( $file['size'] ) || $file['size'] > $max_size ) {
            wp_send_json_error( array( 'message' => __( 'File exceeds maximum size of 5 MB.', 'ada-repair' ) ) );
        }

        // Validate extension.
        $ext = strtolower( pathinfo( $file['name'], PATHINFO_EXTENSION ) );
        if ( 'json' !== $ext ) {
            wp_send_json_error( array( 'message' => __( 'Only .json files are accepted.', 'ada-repair' ) ) );
        }

        // Validate MIME type.
        $finfo = function_exists( 'finfo_open' ) ? finfo_open( FILEINFO_MIME_TYPE ) : null;
        if ( $finfo ) {
            $mime = finfo_file( $finfo, $file['tmp_name'] );
            finfo_close( $finfo );
            $allowed_mimes = array( 'application/json', 'text/plain', 'text/json' );
            if ( ! in_array( $mime, $allowed_mimes, true ) ) {
                wp_send_json_error( array( 'message' => __( 'Invalid file type. Only JSON files are accepted.', 'ada-repair' ) ) );
            }
        }

        // Ensure tmp_name is a valid uploaded file (prevents path injection).
        if ( ! is_uploaded_file( $file['tmp_name'] ) ) {
            wp_send_json_error( array( 'message' => __( 'Invalid upload.', 'ada-repair' ) ) );
        }

        $raw = file_get_contents( $file['tmp_name'] ); // phpcs:ignore
        if ( empty( $raw ) ) {
            wp_send_json_error( array( 'message' => __( 'Uploaded file is empty.', 'ada-repair' ) ) );
        }

        $importer = new ARA_Importer();
        $result   = $importer->import( $raw );

        if ( is_wp_error( $result ) ) {
            wp_send_json_error( array( 'message' => $result->get_error_message() ) );
        }

        wp_send_json_success( $result );
    }

    /** Generate fix plan -------------------------------------------------- */
    public function ajax_generate_plan() {
        ARA_Security::verify_ajax();

        if ( ! ARA_Security::has_api_key() ) {
            wp_send_json_error( array( 'message' => __( 'API key required. Configure it in Settings.', 'ada-repair' ) ) );
        }

        // Rate limiting: max 1 plan generation per 30 seconds.
        $rate_key = 'ara_plan_rate_' . get_current_user_id();
        if ( get_transient( $rate_key ) ) {
            wp_send_json_error( array( 'message' => __( 'Please wait before generating another plan.', 'ada-repair' ) ) );
        }
        set_transient( $rate_key, 1, 30 );

        $run_id = isset( $_POST['run_id'] ) ? absint( $_POST['run_id'] ) : 0;
        if ( ! $run_id || 'ada_audit_run' !== get_post_type( $run_id ) ) {
            wp_send_json_error( array( 'message' => __( 'Invalid audit run.', 'ada-repair' ) ) );
        }

        $planner = new ARA_Fix_Plan( $run_id );
        $plan    = $planner->generate();

        if ( is_wp_error( $plan ) ) {
            wp_send_json_error( array( 'message' => $plan->get_error_message() ) );
        }

        wp_send_json_success( $plan );
    }

    /** Apply fixes -------------------------------------------------------- */
    public function ajax_apply_fixes() {
        ARA_Security::verify_ajax();

        $run_id = isset( $_POST['run_id'] ) ? absint( $_POST['run_id'] ) : 0;
        if ( ! $run_id || 'ada_audit_run' !== get_post_type( $run_id ) ) {
            wp_send_json_error( array( 'message' => __( 'Invalid audit run.', 'ada-repair' ) ) );
        }

        $engine = new ARA_Patch_Engine( $run_id );
        $result = $engine->apply();

        if ( is_wp_error( $result ) ) {
            wp_send_json_error( array( 'message' => $result->get_error_message() ) );
        }

        wp_send_json_success( $result );
    }

    /** Rollback ----------------------------------------------------------- */
    public function ajax_rollback() {
        ARA_Security::verify_ajax();

        $run_id = isset( $_POST['run_id'] ) ? absint( $_POST['run_id'] ) : 0;
        if ( ! $run_id || 'ada_audit_run' !== get_post_type( $run_id ) ) {
            wp_send_json_error( array( 'message' => __( 'Invalid run.', 'ada-repair' ) ) );
        }

        $rollback = new ARA_Rollback( $run_id );
        $result   = $rollback->restore();

        if ( is_wp_error( $result ) ) {
            wp_send_json_error( array( 'message' => $result->get_error_message() ) );
        }

        wp_send_json_success( $result );
    }

    /** Test API key ------------------------------------------------------- */
    public function ajax_test_api_key() {
        ARA_Security::verify_ajax();

        $key = isset( $_POST['api_key'] ) ? sanitize_text_field( wp_unslash( $_POST['api_key'] ) ) : '';
        if ( empty( $key ) ) {
            wp_send_json_error( array( 'message' => __( 'Key is empty.', 'ada-repair' ) ) );
        }

        $ai     = new ARA_AI( $key );
        $result = $ai->test_connection();

        if ( is_wp_error( $result ) ) {
            wp_send_json_error( array( 'message' => $result->get_error_message() ) );
        }

        wp_send_json_success( array( 'message' => __( 'API key is valid!', 'ada-repair' ) ) );
    }

    /** Delete run --------------------------------------------------------- */
    public function ajax_delete_run() {
        ARA_Security::verify_ajax();

        $run_id = isset( $_POST['run_id'] ) ? absint( $_POST['run_id'] ) : 0;
        if ( ! $run_id || 'ada_audit_run' !== get_post_type( $run_id ) ) {
            wp_send_json_error( array( 'message' => __( 'Invalid run.', 'ada-repair' ) ) );
        }

        wp_delete_post( $run_id, true );
        wp_send_json_success( array( 'message' => __( 'Run deleted.', 'ada-repair' ) ) );
    }

    /** Analyze site context ------------------------------------------------ */
    public function ajax_analyze_context() {
        ARA_Security::verify_ajax();

        $analyzer = new ARA_Context_Analyzer();
        $context  = $analyzer->analyze( true );

        wp_send_json_success( array(
            'message' => __( 'Context analysis complete.', 'ada-repair' ),
            'context' => $context,
        ) );
    }

    /** v3.2 — Deep site analysis for Step 1 Analyze tab -------------------- */
    public function ajax_run_site_analysis() {
        ARA_Security::verify_ajax();

        $analyzer = new ARA_Context_Analyzer();
        $context  = $analyzer->analyze( true );
        $summary  = $analyzer->get_ai_summary();
        $env      = $analyzer->get_environment_for_fixes();

        // Build structured sections for the UI.
        $theme    = $context['theme'] ?? array();
        $anatomy  = $context['theme_anatomy'] ?? array();
        $builder  = $context['page_builders'] ?? array();
        $plugins  = $context['plugins'] ?? array();
        $codebase = $context['codebase'] ?? array();
        $perms    = $context['permissions'] ?? array();
        $docs     = $context['theme_documentation'] ?? array();

        // Readiness score: how confident is the analyzer?
        $readiness = $this->calculate_readiness_score( $context );

        wp_send_json_success( array(
            'message'   => __( 'Site analysis complete.', 'ada-repair' ),
            'readiness' => $readiness,
            'sections'  => array(
                'environment' => array(
                    'wp_version'  => $context['wp_version'] ?? '',
                    'php_version' => $context['php_version'] ?? '',
                    'site_url'    => $context['site_url'] ?? '',
                    'analyzed_at' => $context['analyzed_at'] ?? '',
                ),
                'theme' => array(
                    'name'          => $theme['name'] ?? '',
                    'version'       => $theme['version'] ?? '',
                    'is_child'      => $theme['is_child_theme'] ?? false,
                    'parent_name'   => $theme['parent_name'] ?? '',
                    'parent_version' => $theme['parent_version'] ?? '',
                    'template_count' => count( $theme['template_files'] ?? array() ),
                    'template_files' => array_slice( $theme['template_files'] ?? array(), 0, 20 ),
                    'theme_supports' => $theme['theme_supports'] ?? array(),
                ),
                'anatomy' => array(
                    'parent_theme'      => $anatomy['parent_theme'] ?? array(),
                    'region_templates'  => $anatomy['region_templates'] ?? array(),
                    'template_parts'    => $anatomy['template_parts'] ?? array(),
                    'class_prefixes'    => array_slice( $anatomy['class_prefixes'] ?? array(), 0, 10, true ),
                    'companion_plugins' => $anatomy['companion_plugins'] ?? array(),
                    'hooks_detected'    => $anatomy['hooks_detected'] ?? array(),
                ),
                'page_builder' => array(
                    'active'       => $builder['active_builder'] ?? '',
                    'version'      => $builder['builder_version'] ?? '',
                    'prefixes'     => $builder['class_prefixes'] ?? array(),
                    'structure'    => $builder['output_structure'] ?? array(),
                    'shortcodes'   => array_slice( $builder['shortcodes'] ?? array(), 0, 20 ),
                    'has_a11y_api' => $builder['accessibility_api'] ?? false,
                ),
                'plugins' => array(
                    'page_builders' => $plugins['page_builders'] ?? array(),
                    'form_plugins'  => $plugins['form_plugins'] ?? array(),
                    'slider_plugins' => $plugins['slider_plugins'] ?? array(),
                    'menu_plugins'  => $plugins['menu_plugins'] ?? array(),
                    'other_count'   => count( $plugins['other_plugins'] ?? array() ),
                ),
                'codebase' => array(
                    'menus'           => $codebase['menus'] ?? array(),
                    'custom_post_types' => $codebase['custom_post_types'] ?? array(),
                    'sidebars'        => $codebase['sidebars'] ?? array(),
                    'shortcodes'      => array_slice( $codebase['shortcodes'] ?? array(), 0, 20 ),
                    'nav_walkers'     => $codebase['nav_walkers'] ?? array(),
                    'theme_framework' => $codebase['theme_framework'] ?? '',
                ),
                'permissions' => $perms,
                'documentation' => array(
                    'files_found' => $docs['files_found'] ?? array(),
                    'total_size'  => $docs['total_size'] ?? 0,
                    'summary'     => $docs['summary'] ?? '',
                ),
            ),
            'ai_summary' => $summary,
        ) );
    }

    /**
     * Calculate readiness score for fix generation.
     *
     * @param  array $context Full context map.
     * @return array score, level, checks.
     */
    private function calculate_readiness_score( $context ) {
        $checks = array();
        $score  = 0;
        $max    = 0;

        // 1. Child theme active (required).
        $max += 20;
        $has_child = ! empty( $context['theme']['is_child_theme'] );
        $checks['child_theme'] = array(
            'label'  => 'Child theme active',
            'status' => $has_child ? 'pass' : 'fail',
            'detail' => $has_child ? $context['theme']['name'] : 'No child theme — required for safe patching',
            'weight' => 20,
        );
        if ( $has_child ) $score += 20;

        // 2. Write permissions.
        $max += 15;
        $writable = ! empty( $context['permissions']['child_theme_writable'] );
        $checks['write_access'] = array(
            'label'  => 'Write access to child theme',
            'status' => $writable ? 'pass' : 'fail',
            'detail' => $writable ? 'Files can be created in child theme' : 'Cannot write to child theme directory',
            'weight' => 15,
        );
        if ( $writable ) $score += 15;

        // 3. Theme anatomy detected.
        $max += 15;
        $has_anatomy = ! empty( $context['theme_anatomy']['region_templates'] );
        $checks['theme_anatomy'] = array(
            'label'  => 'Theme structure mapped',
            'status' => $has_anatomy ? 'pass' : 'warn',
            'detail' => $has_anatomy
                ? count( $context['theme_anatomy']['region_templates'] ) . ' template regions detected'
                : 'Could not map template structure',
            'weight' => 15,
        );
        if ( $has_anatomy ) $score += 15;

        // 4. Page builder detected (if any).
        $max += 10;
        $builder = $context['page_builders']['active_builder'] ?? '';
        if ( ! empty( $builder ) ) {
            $checks['page_builder'] = array(
                'label'  => 'Page builder identified',
                'status' => 'pass',
                'detail' => ucfirst( $builder ) . ' v' . ( $context['page_builders']['builder_version'] ?? '' ),
                'weight' => 10,
            );
            $score += 10;
        } else {
            $checks['page_builder'] = array(
                'label'  => 'Page builder',
                'status' => 'info',
                'detail' => 'No page builder detected — standard theme templates will be targeted',
                'weight' => 10,
            );
            $score += 10; // Not having a builder is fine.
        }

        // 5. Class prefixes detected.
        $max += 10;
        $prefix_count = count( $context['theme_anatomy']['class_prefixes'] ?? array() );
        $checks['class_prefixes'] = array(
            'label'  => 'CSS class prefixes detected',
            'status' => $prefix_count > 0 ? 'pass' : 'warn',
            'detail' => $prefix_count > 0
                ? $prefix_count . ' unique prefixes found for specificity scoping'
                : 'No class prefixes detected',
            'weight' => 10,
        );
        if ( $prefix_count > 0 ) $score += 10;

        // 6. API key configured.
        $max += 15;
        $has_key = ARA_Security::has_api_key();
        $checks['api_key'] = array(
            'label'  => 'OpenAI API key configured',
            'status' => $has_key ? 'pass' : 'warn',
            'detail' => $has_key ? 'AI-powered fix generation available' : 'API key needed for AI fixes — pattern fixes still work',
            'weight' => 15,
        );
        if ( $has_key ) $score += 15;

        // 7. Theme documentation found.
        $max += 10;
        $doc_count = count( $context['theme_documentation']['files_found'] ?? array() );
        $checks['documentation'] = array(
            'label'  => 'Theme documentation found',
            'status' => $doc_count > 0 ? 'pass' : 'info',
            'detail' => $doc_count > 0
                ? $doc_count . ' documentation files read (' . ( $context['theme_documentation']['total_size'] ?? 0 ) . ' KB)'
                : 'No documentation files found — analysis based on code scanning only',
            'weight' => 10,
        );
        if ( $doc_count > 0 ) $score += 10;

        // 8. Companion plugins detected.
        $max += 5;
        $comp_count = count( $context['theme_anatomy']['companion_plugins'] ?? array() );
        $checks['companions'] = array(
            'label'  => 'Companion plugins',
            'status' => 'info',
            'detail' => $comp_count > 0
                ? $comp_count . ' companion plugin(s) identified'
                : 'No companion plugins detected',
            'weight' => 5,
        );
        $score += 5; // Info only — both states are fine.

        $pct = $max > 0 ? round( ( $score / $max ) * 100 ) : 0;
        $level = 'low';
        if ( $pct >= 80 ) $level = 'high';
        elseif ( $pct >= 60 ) $level = 'medium';

        return array(
            'score'  => $pct,
            'level'  => $level,
            'checks' => $checks,
        );
    }

    /** Test write access -------------------------------------------------- */
    public function ajax_test_write() {
        ARA_Security::verify_ajax();

        $analyzer = new ARA_Context_Analyzer();
        $result   = $analyzer->test_file_creation();

        if ( $result ) {
            wp_send_json_success( array( 'message' => __( 'Write access confirmed — files can be created in the child theme.', 'ada-repair' ) ) );
        } else {
            wp_send_json_error( array( 'message' => __( 'Write test failed. Check file permissions on the child theme directory.', 'ada-repair' ) ) );
        }
    }

    /** Generate child theme scaffold -------------------------------------- */
    public function ajax_generate_scaffold() {
        ARA_Security::verify_ajax();

        $result = ARA_Child_Theme::generate_child_theme_scaffold();

        if ( is_wp_error( $result ) ) {
            wp_send_json_error( array( 'message' => $result->get_error_message() ) );
        }

        wp_send_json_success( array(
            'message' => $result['message'],
            'path'    => $result['path'],
        ) );
    }

    /** Analyze patterns (preview only, no plan generation) ----------------- */
    public function ajax_analyze_patterns() {
        ARA_Security::verify_ajax();

        $run_id = isset( $_POST['run_id'] ) ? absint( $_POST['run_id'] ) : 0;
        if ( ! $run_id || 'ada_audit_run' !== get_post_type( $run_id ) ) {
            wp_send_json_error( array( 'message' => __( 'Invalid audit run.', 'ada-repair' ) ) );
        }

        $findings = get_post_meta( $run_id, '_ara_findings', true );
        if ( empty( $findings ) || ! is_array( $findings ) ) {
            wp_send_json_error( array( 'message' => __( 'No findings found for this run.', 'ada-repair' ) ) );
        }

        $engine = new ARA_Pattern_Engine();
        $engine->cluster_findings( $findings );
        $engine->classify_scope();
        $strategy = $engine->build_global_strategy();

        wp_send_json_success( array(
            'message'  => __( 'Pattern analysis complete.', 'ada-repair' ),
            'patterns' => $engine->get_patterns(),
            'strategy' => $engine->get_strategy_summary(),
        ) );
    }

    /** Pattern decision (approve/skip/override) -v3.1 -------------- */
    public function ajax_pattern_decision() {
        ARA_Security::verify_ajax();

        $run_id     = isset( $_POST['run_id'] ) ? absint( $_POST['run_id'] ) : 0;
        $pattern_id = isset( $_POST['pattern_id'] ) ? sanitize_text_field( wp_unslash( $_POST['pattern_id'] ) ) : '';
        $decision   = isset( $_POST['decision'] ) ? sanitize_text_field( wp_unslash( $_POST['decision'] ) ) : '';

        if ( ! $run_id || 'ada_audit_run' !== get_post_type( $run_id ) || empty( $pattern_id ) ) {
            wp_send_json_error( array( 'message' => __( 'Invalid parameters.', 'ada-repair' ) ) );
        }

        $decisions = get_post_meta( $run_id, '_ara_pattern_decisions', true );
        if ( ! is_array( $decisions ) ) $decisions = array();

        if ( 'override_scope' === $decision ) {
            $override = isset( $_POST['override_scope'] ) ? sanitize_text_field( wp_unslash( $_POST['override_scope'] ) ) : '';
            if ( ! isset( $decisions[ $pattern_id ] ) ) {
                $decisions[ $pattern_id ] = array( 'action' => '', 'override_scope' => '' );
            }
            $decisions[ $pattern_id ]['override_scope'] = $override;
        } else {
            $decisions[ $pattern_id ] = array(
                'action'         => $decision,
                'override_scope' => isset( $decisions[ $pattern_id ]['override_scope'] ) ? $decisions[ $pattern_id ]['override_scope'] : '',
                'timestamp'      => current_time( 'mysql' ),
            );
        }

        update_post_meta( $run_id, '_ara_pattern_decisions', $decisions );

        // Build summary.
        $approved = count( array_filter( $decisions, function( $d ) { return 'approve' === ( $d['action'] ?? '' ); } ) );
        $skipped  = count( array_filter( $decisions, function( $d ) { return 'skip' === ( $d['action'] ?? '' ); } ) );
        $groups   = get_post_meta( $run_id, '_ara_automation_pattern_groups', true );
        $total    = is_array( $groups ) ? count( $groups ) : 0;

        wp_send_json_success( array(
            'message' => __( 'Decision saved.', 'ada-repair' ),
            'summary' => array(
                'approved' => $approved,
                'skipped'  => $skipped,
                'pending'  => max( 0, $total - $approved - $skipped ),
            ),
        ) );
    }

    /** Bulk pattern decision (approve all / skip all) -v3.1 ----------- */
    public function ajax_bulk_pattern_decision() {
        ARA_Security::verify_ajax();

        $run_id   = isset( $_POST['run_id'] ) ? absint( $_POST['run_id'] ) : 0;
        $decision = isset( $_POST['decision'] ) ? sanitize_text_field( wp_unslash( $_POST['decision'] ) ) : '';

        if ( ! $run_id || 'ada_audit_run' !== get_post_type( $run_id ) || ! in_array( $decision, array( 'approve', 'skip' ), true ) ) {
            wp_send_json_error( array( 'message' => __( 'Invalid parameters.', 'ada-repair' ) ) );
        }

        $groups = get_post_meta( $run_id, '_ara_automation_pattern_groups', true );
        if ( ! is_array( $groups ) ) $groups = array();

        $decisions = get_post_meta( $run_id, '_ara_pattern_decisions', true );
        if ( ! is_array( $decisions ) ) $decisions = array();

        foreach ( $groups as $idx => $group ) {
            $pid = $group['pattern_id'] ?? 'pattern-' . ( $idx + 1 );
            $decisions[ $pid ] = array(
                'action'         => $decision,
                'override_scope' => isset( $decisions[ $pid ]['override_scope'] ) ? $decisions[ $pid ]['override_scope'] : '',
                'timestamp'      => current_time( 'mysql' ),
            );
        }

        update_post_meta( $run_id, '_ara_pattern_decisions', $decisions );

        $approved = count( array_filter( $decisions, function( $d ) { return 'approve' === ( $d['action'] ?? '' ); } ) );
        $skipped  = count( array_filter( $decisions, function( $d ) { return 'skip' === ( $d['action'] ?? '' ); } ) );

        wp_send_json_success( array(
            'message' => sprintf( __( 'All patterns marked as %s.', 'ada-repair' ), $decision ),
            'summary' => array(
                'approved' => $approved,
                'skipped'  => $skipped,
                'pending'  => 0,
            ),
        ) );
    }

    /* ══════════════════════════════════════════════════════════════
       REST API — Direct Import from Desktop App
       ══════════════════════════════════════════════════════════════ */

    /** Register REST API routes ------------------------------------------- */
    public function register_rest_routes() {
        register_rest_route( 'ada-repair/v1', '/import', array(
            'methods'             => 'POST',
            'callback'            => array( $this, 'rest_import_report' ),
            'permission_callback' => function () {
                return current_user_can( 'manage_options' );
            },
        ) );

        register_rest_route( 'ada-repair/v1', '/status', array(
            'methods'             => 'GET',
            'callback'            => array( $this, 'rest_status' ),
            'permission_callback' => function () {
                return current_user_can( 'manage_options' );
            },
        ) );

        /* ── Visual Verification Layer (VVL) Endpoints ──────────── */

        register_rest_route( 'ada-repair/v1', '/verify', array(
            'methods'             => 'POST',
            'callback'            => array( $this, 'rest_verify' ),
            'permission_callback' => function () {
                return current_user_can( 'manage_options' );
            },
        ) );

        register_rest_route( 'ada-repair/v1', '/verify-status/(?P<run_id>\d+)', array(
            'methods'             => 'GET',
            'callback'            => array( $this, 'rest_verify_status' ),
            'permission_callback' => function () {
                return current_user_can( 'manage_options' );
            },
        ) );

        register_rest_route( 'ada-repair/v1', '/rollback-if-failed', array(
            'methods'             => 'POST',
            'callback'            => array( $this, 'rest_rollback_if_failed' ),
            'permission_callback' => function () {
                return current_user_can( 'manage_options' );
            },
        ) );

        register_rest_route( 'ada-repair/v1', '/remediate-retry', array(
            'methods'             => 'POST',
            'callback'            => array( $this, 'rest_remediate_retry' ),
            'permission_callback' => function () {
                return current_user_can( 'manage_options' );
            },
        ) );
    }

    /** REST: Import report via JSON body ---------------------------------- */
    public function rest_import_report( $request ) {
        $body = $request->get_body();

        if ( empty( $body ) ) {
            return new WP_REST_Response( array(
                'success' => false,
                'message' => __( 'Request body is empty.', 'ada-repair' ),
            ), 400 );
        }

        $importer = new ARA_Importer();
        $result   = $importer->import( $body );

        if ( is_wp_error( $result ) ) {
            return new WP_REST_Response( array(
                'success' => false,
                'code'    => $result->get_error_code(),
                'message' => $result->get_error_message(),
            ), 422 );
        }

        return new WP_REST_Response( array(
            'success' => true,
            'data'    => $result,
        ), 201 );
    }

    /** REST: Plugin status check ------------------------------------------ */
    public function rest_status( $request ) {
        $theme    = wp_get_theme();
        $has_child = (bool) $theme->parent();

        return new WP_REST_Response( array(
            'success' => true,
            'data'    => array(
                'plugin_version' => ARA_VERSION,
                'has_api_key'    => ARA_Security::has_api_key(),
                'has_child_theme' => $has_child,
                'active_theme'   => $theme->get( 'Name' ),
                'wp_version'     => get_bloginfo( 'version' ),
                'php_version'    => phpversion(),
                'accepted_formats' => array( 'automation', 'app', 'legacy' ),
            ),
        ), 200 );
    }
    /* ══════════════════════════════════════════════════════════════
       VISUAL VERIFICATION LAYER (VVL) — REST Handlers
       ══════════════════════════════════════════════════════════════ */

    /**
     * POST /verify — Receive verification results from ADA-CEO desktop app.
     *
     * Expects JSON body: {
     *   run_id:              int,
     *   health_score:        float (0-1),
     *   pixel_drift:         float (0-1),
     *   fixes_verified:      int,
     *   fixes_total:         int,
     *   new_issues_found:    int,
     *   regressions:         array,
     *   screenshots:         { before: {}, after: {} },
     *   structural_results:  array,
     *   passed:              bool,
     *   iteration:           int,
     * }
     */
    public function rest_verify( $request ) {
        $body = json_decode( $request->get_body(), true );

        if ( empty( $body['run_id'] ) ) {
            return new WP_REST_Response( array( 'success' => false, 'message' => 'run_id required.' ), 400 );
        }

        $run_id = absint( $body['run_id'] );
        $post   = get_post( $run_id );

        if ( ! $post || 'ada_audit_run' !== $post->post_type ) {
            return new WP_REST_Response( array( 'success' => false, 'message' => 'Invalid run ID.' ), 404 );
        }

        $result = array(
            'health_score'       => floatval( $body['health_score'] ?? 0 ),
            'pixel_drift'        => floatval( $body['pixel_drift'] ?? 0 ),
            'fixes_verified'     => intval( $body['fixes_verified'] ?? 0 ),
            'fixes_total'        => intval( $body['fixes_total'] ?? 0 ),
            'new_issues_found'   => intval( $body['new_issues_found'] ?? 0 ),
            'regressions'        => $body['regressions'] ?? array(),
            'screenshots'        => $body['screenshots'] ?? array(),
            'structural_results' => $body['structural_results'] ?? array(),
            'passed'             => ! empty( $body['passed'] ),
            'iteration'          => intval( $body['iteration'] ?? 1 ),
            'verified_at'        => current_time( 'mysql' ),
        );

        // Store verification result.
        $history = get_post_meta( $run_id, '_ara_verification_history', true );
        if ( ! is_array( $history ) ) {
            $history = array();
        }
        $history[] = $result;
        update_post_meta( $run_id, '_ara_verification_history', $history );
        update_post_meta( $run_id, '_ara_verification_result', $result );

        if ( $result['passed'] ) {
            update_post_meta( $run_id, '_ara_status', 'verified' );
            update_post_meta( $run_id, '_ara_verification_status', 'passed' );
            update_post_meta( $run_id, '_ara_verified_at', current_time( 'mysql' ) );
        } else {
            update_post_meta( $run_id, '_ara_verification_status', 'failed' );
            update_post_meta( $run_id, '_ara_verification_failed_at', current_time( 'mysql' ) );
        }

        return new WP_REST_Response( array(
            'success' => true,
            'status'  => $result['passed'] ? 'verified' : 'failed',
            'data'    => $result,
        ), 200 );
    }

    /**
     * GET /verify-status/{run_id} — Return current verification state.
     */
    public function rest_verify_status( $request ) {
        $run_id = absint( $request['run_id'] );
        $post   = get_post( $run_id );

        if ( ! $post || 'ada_audit_run' !== $post->post_type ) {
            return new WP_REST_Response( array( 'success' => false, 'message' => 'Invalid run ID.' ), 404 );
        }

        $status  = get_post_meta( $run_id, '_ara_verification_status', true );
        $result  = get_post_meta( $run_id, '_ara_verification_result', true );
        $history = get_post_meta( $run_id, '_ara_verification_history', true );

        return new WP_REST_Response( array(
            'success'  => true,
            'run_id'   => $run_id,
            'status'   => $status ?: 'none',
            'result'   => $result ?: null,
            'history'  => is_array( $history ) ? $history : array(),
            'iterations' => is_array( $history ) ? count( $history ) : 0,
        ), 200 );
    }

    /**
     * POST /rollback-if-failed — Auto-rollback if verification failed.
     */
    public function rest_rollback_if_failed( $request ) {
        $body   = json_decode( $request->get_body(), true );
        $run_id = absint( $body['run_id'] ?? 0 );

        if ( ! $run_id ) {
            return new WP_REST_Response( array( 'success' => false, 'message' => 'run_id required.' ), 400 );
        }

        $status = get_post_meta( $run_id, '_ara_verification_status', true );

        if ( 'failed' !== $status ) {
            return new WP_REST_Response( array(
                'success' => false,
                'message' => 'Run is not in failed verification state. Current: ' . ( $status ?: 'none' ),
            ), 400 );
        }

        $rollback = new ARA_Rollback( $run_id );
        if ( ! $rollback->has_snapshot() ) {
            return new WP_REST_Response( array( 'success' => false, 'message' => 'No rollback snapshot available.' ), 400 );
        }

        $result = $rollback->restore();
        if ( is_wp_error( $result ) ) {
            return new WP_REST_Response( array(
                'success' => false,
                'message' => $result->get_error_message(),
            ), 500 );
        }

        update_post_meta( $run_id, '_ara_verification_status', 'rolled_back' );

        return new WP_REST_Response( array(
            'success' => true,
            'data'    => $result,
        ), 200 );
    }

    /**
     * POST /remediate-retry — Accept failed findings, regenerate fixes, re-apply.
     *
     * Expects: { run_id, failed_findings: [...], iteration, context_updates }
     * This creates an iterative remediation loop:
     *   verify → identify failures → re-generate targeted fixes → re-apply → re-verify
     */
    public function rest_remediate_retry( $request ) {
        $body   = json_decode( $request->get_body(), true );
        $run_id = absint( $body['run_id'] ?? 0 );

        if ( ! $run_id ) {
            return new WP_REST_Response( array( 'success' => false, 'message' => 'run_id required.' ), 400 );
        }

        $failed_findings  = $body['failed_findings'] ?? array();
        $iteration        = intval( $body['iteration'] ?? 1 );
        $context_updates  = $body['context_updates'] ?? array();
        $regressions      = $body['regressions'] ?? array();

        if ( empty( $failed_findings ) ) {
            return new WP_REST_Response( array( 'success' => false, 'message' => 'No failed findings to retry.' ), 400 );
        }

        // Cap iterations to prevent infinite loops.
        if ( $iteration > 5 ) {
            return new WP_REST_Response( array(
                'success' => false,
                'message' => 'Maximum remediation iterations (5) reached. Manual review required.',
            ), 400 );
        }

        // Build enhanced context for the AI with failure feedback.
        $context = array();
        $analyzer = new ARA_Context_Analyzer();
        $ctx = $analyzer->analyze();
        $context['ai_summary'] = $analyzer->get_ai_summary();
        $context['theme'] = isset( $ctx['theme']['name'] ) ? $ctx['theme']['name'] : '';

        // Add remediation feedback to the AI context.
        $context['remediation_feedback'] = array(
            'iteration'          => $iteration,
            'previously_failed'  => true,
            'failure_reasons'    => $context_updates,
            'regressions'        => $regressions,
            'instruction'        => 'Previous fixes for these findings failed verification. '
                . 'The fixes either did not resolve the issue, caused visual regressions, or broke layout. '
                . 'Generate REVISED fixes with: (1) Higher CSS specificity using !important and deeper selectors, '
                . '(2) More defensive JS with null checks and MutationObserver for dynamic content, '
                . '(3) Avoid broad selectors that affect unrelated elements. '
                . 'Study the regression details below to avoid repeating the same mistakes.',
        );

        // Generate new fixes via AI.
        $ai = new ARA_AI();
        $new_fixes = $ai->generate_fixes( $failed_findings, $context );

        if ( is_wp_error( $new_fixes ) ) {
            return new WP_REST_Response( array(
                'success' => false,
                'message' => 'AI fix regeneration failed: ' . $new_fixes->get_error_message(),
            ), 500 );
        }

        // Merge new fixes into the plan — replace failed fixes, keep working ones.
        $plan = get_post_meta( $run_id, '_ara_fix_plan', true );
        if ( ! is_array( $plan ) || empty( $plan['accepted'] ) ) {
            $plan = array( 'accepted' => array() );
        }

        $failed_ids = wp_list_pluck( $failed_findings, 'finding_id' );

        // Remove old failed fixes.
        $plan['accepted'] = array_filter( $plan['accepted'], function( $fix ) use ( $failed_ids ) {
            return ! in_array( $fix['finding_id'] ?? '', $failed_ids, true );
        } );

        // Add regenerated fixes.
        foreach ( $new_fixes as $fix ) {
            $fix['iteration']  = $iteration;
            $fix['regenerated'] = true;
            $plan['accepted'][] = $fix;
        }

        $plan['accepted'] = array_values( $plan['accepted'] );
        update_post_meta( $run_id, '_ara_fix_plan', $plan );

        // Rollback current fixes before re-applying.
        $rollback = new ARA_Rollback( $run_id );
        if ( $rollback->has_snapshot() ) {
            $rollback->restore();
        }

        // Re-apply with updated plan.
        $patch = new ARA_Patch_Engine( $run_id );
        $apply_result = $patch->apply();

        if ( is_wp_error( $apply_result ) ) {
            return new WP_REST_Response( array(
                'success'   => false,
                'message'   => 'Re-apply failed: ' . $apply_result->get_error_message(),
                'iteration' => $iteration,
            ), 500 );
        }

        // Store iteration metadata.
        update_post_meta( $run_id, '_ara_remediation_iteration', $iteration );

        return new WP_REST_Response( array(
            'success'        => true,
            'iteration'      => $iteration,
            'fixes_replaced' => count( $failed_ids ),
            'new_fixes'      => count( $new_fixes ),
            'apply_result'   => $apply_result,
            'message'        => sprintf(
                'Iteration %d: Regenerated %d fixes, re-applied. Ready for re-verification.',
                $iteration,
                count( $new_fixes )
            ),
        ), 200 );
    }
}

/* ── Boot ──────────────────────────────────────────────────────── */
ADA_Repair_Automation::get_instance();
