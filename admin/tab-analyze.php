<?php
/**
 * Analyze Site tab – Step 1 of the ADA Repair wizard.
 *
 * Runs the full context analyzer and displays a structured summary so the user
 * can confirm the AI understands their WordPress environment before proceeding.
 *
 * @package ADA_Repair_Automation
 * @since   3.2.0
 */

defined( 'ABSPATH' ) || exit;
?>

<div class="ara-analyze-tab" id="ara-analyze-tab">

    <!-- Hero CTA ----------------------------------------------------------- -->
    <div class="ara-analyze-hero">
        <div class="ara-hero-icon">
            <span class="dashicons dashicons-search"></span>
        </div>
        <h2><?php esc_html_e( 'Site &amp; Theme Analysis', 'ada-repair' ); ?></h2>
        <p class="ara-hero-desc">
            <?php esc_html_e(
                'Before generating any fixes, the AI needs to deeply understand your WordPress environment — '
                . 'your theme structure, page builder, CSS prefixes, hooks, template hierarchy, and any available '
                . 'documentation. Click below to run a comprehensive analysis.',
                'ada-repair'
            ); ?>
        </p>
        <button type="button" id="ara-run-analysis" class="button button-primary button-hero">
            <span class="dashicons dashicons-welcome-view-site"></span>
            <?php esc_html_e( 'Analyze Site', 'ada-repair' ); ?>
        </button>
        <div id="ara-analysis-spinner" class="ara-spinner-inline" style="display:none;">
            <span class="spinner is-active"></span>
            <span><?php esc_html_e( 'Scanning environment…', 'ada-repair' ); ?></span>
        </div>
    </div>

    <!-- Results container (hidden until analysis runs) --------------------- -->
    <div id="ara-analysis-results" class="ara-analysis-results" style="display:none;">

        <!-- Readiness Score ------------------------------------------------ -->
        <div class="ara-analysis-section ara-readiness-section">
            <h3>
                <span class="dashicons dashicons-chart-bar"></span>
                <?php esc_html_e( 'Readiness Score', 'ada-repair' ); ?>
            </h3>
            <div class="ara-readiness-gauge">
                <div class="ara-gauge-ring" id="ara-gauge-ring">
                    <span class="ara-gauge-pct" id="ara-gauge-pct">0%</span>
                </div>
                <span class="ara-gauge-label" id="ara-gauge-label"></span>
            </div>
            <div class="ara-readiness-checks" id="ara-readiness-checks"></div>
        </div>

        <!-- Environment ----------------------------------------------------- -->
        <div class="ara-analysis-section">
            <h3>
                <span class="dashicons dashicons-admin-tools"></span>
                <?php esc_html_e( 'Environment', 'ada-repair' ); ?>
            </h3>
            <div class="ara-env-grid" id="ara-env-grid"></div>
        </div>

        <!-- Theme ----------------------------------------------------------- -->
        <div class="ara-analysis-section">
            <h3>
                <span class="dashicons dashicons-admin-appearance"></span>
                <?php esc_html_e( 'Theme', 'ada-repair' ); ?>
            </h3>
            <div id="ara-theme-info" class="ara-info-grid"></div>
        </div>

        <!-- Theme Anatomy --------------------------------------------------- -->
        <div class="ara-analysis-section">
            <h3>
                <span class="dashicons dashicons-layout"></span>
                <?php esc_html_e( 'Theme Anatomy', 'ada-repair' ); ?>
            </h3>
            <div id="ara-anatomy-info"></div>
        </div>

        <!-- Page Builder ---------------------------------------------------- -->
        <div class="ara-analysis-section" id="ara-builder-section" style="display:none;">
            <h3>
                <span class="dashicons dashicons-editor-table"></span>
                <?php esc_html_e( 'Page Builder', 'ada-repair' ); ?>
            </h3>
            <div id="ara-builder-info" class="ara-info-grid"></div>
        </div>

        <!-- Plugins --------------------------------------------------------- -->
        <div class="ara-analysis-section">
            <h3>
                <span class="dashicons dashicons-admin-plugins"></span>
                <?php esc_html_e( 'Relevant Plugins', 'ada-repair' ); ?>
            </h3>
            <div id="ara-plugins-info"></div>
        </div>

        <!-- Documentation --------------------------------------------------- -->
        <div class="ara-analysis-section" id="ara-docs-section" style="display:none;">
            <h3>
                <span class="dashicons dashicons-media-document"></span>
                <?php esc_html_e( 'Theme Documentation', 'ada-repair' ); ?>
            </h3>
            <div id="ara-docs-info"></div>
        </div>

        <!-- Permissions ----------------------------------------------------- -->
        <div class="ara-analysis-section">
            <h3>
                <span class="dashicons dashicons-lock"></span>
                <?php esc_html_e( 'Permissions &amp; Write Access', 'ada-repair' ); ?>
            </h3>
            <div id="ara-perms-info" class="ara-info-grid"></div>
        </div>

        <!-- AI Summary (collapsible) --------------------------------------- -->
        <div class="ara-analysis-section ara-summary-section">
            <h3 class="ara-collapsible" id="ara-summary-toggle">
                <span class="dashicons dashicons-editor-code"></span>
                <?php esc_html_e( 'Full AI Summary (sent to code generator)', 'ada-repair' ); ?>
                <span class="dashicons dashicons-arrow-down-alt2 ara-collapse-icon"></span>
            </h3>
            <div class="ara-summary-body" id="ara-summary-body" style="display:none;">
                <pre id="ara-ai-summary-text"></pre>
            </div>
        </div>

        <!-- Proceed --------------------------------------------------------- -->
        <div class="ara-analysis-proceed">
            <button type="button" id="ara-proceed-import" class="button button-primary button-hero">
                <?php esc_html_e( 'Proceed to Import →', 'ada-repair' ); ?>
            </button>
            <button type="button" id="ara-rerun-analysis" class="button button-secondary">
                <span class="dashicons dashicons-update"></span>
                <?php esc_html_e( 'Re-run Analysis', 'ada-repair' ); ?>
            </button>
        </div>

    </div><!-- /.ara-analysis-results -->
</div><!-- /.ara-analyze-tab -->
