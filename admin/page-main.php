<?php
/**
 * Main admin page — step-based wizard with unified branding.
 * v3.1 — 4-Step Workflow: Import → Review Patterns → Fix Plan → Apply
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$active_tab = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'analyze'; // phpcs:ignore

// Wizard steps (primary workflow) — v3.2: Analyze Site is Step 1.
$wizard_steps = array(
    'analyze'  => array( 'label' => __( 'Analyze Site', 'ada-repair' ), 'number' => 1, 'icon' => 'dashicons-search' ),
    'import'   => array( 'label' => __( 'Import', 'ada-repair' ), 'number' => 2, 'icon' => 'dashicons-upload' ),
    'patterns' => array( 'label' => __( 'Review Patterns', 'ada-repair' ), 'number' => 3, 'icon' => 'dashicons-networking' ),
    'plan'     => array( 'label' => __( 'Fix Plan', 'ada-repair' ), 'number' => 4, 'icon' => 'dashicons-lightbulb' ),
    'preview'  => array( 'label' => __( 'Apply Fixes', 'ada-repair' ), 'number' => 5, 'icon' => 'dashicons-hammer' ),
);

// Supporting tabs — now in sidebar submenus, but still renderable via tab parameter.
$support_tabs = array( 'findings', 'context', 'history', 'settings' );

// Ensure 'analyze' is always treated as a wizard step (it's the default landing).

// Handle settings save.
if ( 'settings' === $active_tab && isset( $_POST['ara_save_settings'] ) ) {
    check_admin_referer( 'ara_settings' );
    ARA_Security::save_settings( $_POST );
    echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Settings saved.', 'ada-repair' ) . '</p></div>';
}

// Determine active wizard step.
$wizard_step_keys = array_keys( $wizard_steps );
$current_step_idx = array_search( $active_tab, $wizard_step_keys, true );
$is_wizard_step   = false !== $current_step_idx;
$is_support_tab   = in_array( $active_tab, $support_tabs, true );
?>
<div class="wrap ara-wrap">
    <!-- ── Branded Header ────────────────────────────────────────── -->
    <div class="ara-brand-header">
        <div class="ara-brand-logo">
            <span class="dashicons dashicons-universal-access-alt"></span>
            <div>
                <h1><?php esc_html_e( 'ADA Repair Automation', 'ada-repair' ); ?></h1>
                <span class="ara-brand-subtitle"><?php esc_html_e( 'Powered by ADA-CEO Desktop Auditor', 'ada-repair' ); ?></span>
            </div>
        </div>
        <div class="ara-brand-version">
            <span class="ara-version-badge">v<?php echo esc_html( ARA_VERSION ); ?></span>
        </div>
    </div>

    <?php if ( ! ARA_Security::has_api_key() && 'settings' !== $active_tab ) : ?>
        <div class="ara-alert ara-alert--warning">
            <span class="dashicons dashicons-warning"></span>
            <div>
                <strong><?php esc_html_e( 'API key not configured.', 'ada-repair' ); ?></strong>
                <?php esc_html_e( 'You can import and review reports, but fix generation requires an API key.', 'ada-repair' ); ?>
                <a href="<?php echo esc_url( admin_url( 'admin.php?page=ara-settings' ) ); ?>">
                    <?php esc_html_e( 'Go to Settings →', 'ada-repair' ); ?>
                </a>
            </div>
        </div>
    <?php endif; ?>

    <!-- ── Wizard Progress Bar ───────────────────────────────────── -->
    <?php if ( $is_wizard_step ) : ?>
    <div class="ara-wizard-progress">
        <?php foreach ( $wizard_steps as $slug => $step ) :
            $step_idx = array_search( $slug, $wizard_step_keys, true );
            $state = '';
            if ( $step_idx < $current_step_idx ) $state = 'completed';
            elseif ( $step_idx === $current_step_idx ) $state = 'active';
            else $state = 'upcoming';
        ?>
        <a href="<?php echo esc_url( admin_url( 'admin.php?page=ara-dashboard&tab=' . $slug . ( isset( $_GET['run'] ) ? '&run=' . absint( $_GET['run'] ) : '' ) ) ); ?>"
           class="ara-wizard-step ara-wizard-step--<?php echo esc_attr( $state ); ?>">
            <div class="ara-step-indicator">
                <?php if ( 'completed' === $state ) : ?>
                    <span class="dashicons dashicons-yes-alt"></span>
                <?php else : ?>
                    <span class="ara-step-number"><?php echo intval( $step['number'] ); ?></span>
                <?php endif; ?>
            </div>
            <div class="ara-step-label">
                <span class="dashicons <?php echo esc_attr( $step['icon'] ); ?>"></span>
                <?php echo esc_html( $step['label'] ); ?>
            </div>
        </a>
        <?php if ( $step['number'] < 5 ) : ?>
            <div class="ara-step-connector <?php echo $step_idx < $current_step_idx ? 'ara-step-connector--done' : ''; ?>"></div>
        <?php endif; ?>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <!-- ── Tab Content ───────────────────────────────────────────── -->
    <div class="ara-tab-content">
        <?php
        $tab_file = ARA_PLUGIN_DIR . 'admin/tab-' . $active_tab . '.php';
        if ( file_exists( $tab_file ) ) {
            include $tab_file;
        } else {
            echo '<p>' . esc_html__( 'Tab not found.', 'ada-repair' ) . '</p>';
        }
        ?>
    </div>
</div>
