<?php
/**
 * Tab: Import Report — Step 1 of the wizard.
 * Upload JSON audit report (automation_report.json or human report).
 * v3.1 — Unified branding, automation report detection, validation summary.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Existing runs.
$runs = get_posts( array(
    'post_type'      => 'ada_audit_run',
    'posts_per_page' => 50,
    'orderby'        => 'date',
    'order'          => 'DESC',
) );
?>

<div class="ara-card ara-card--branded">
    <div class="ara-card-header">
        <h2>
            <span class="dashicons dashicons-upload" style="color:var(--ara-primary);"></span>
            <?php esc_html_e( 'Step 1: Import Audit Report', 'ada-repair' ); ?>
        </h2>
        <p class="ara-text-muted">
            <?php esc_html_e( 'Upload an automation_report.json from the ADA-CEO desktop app for the best experience, or any JSON audit report. The format is auto-detected.', 'ada-repair' ); ?>
        </p>
    </div>

    <div class="ara-format-cards">
        <div class="ara-format-card ara-format-card--recommended">
            <div class="ara-format-badge"><?php esc_html_e( 'Recommended', 'ada-repair' ); ?></div>
            <span class="dashicons dashicons-media-code" style="font-size:32px;color:var(--ara-primary);"></span>
            <h4><?php esc_html_e( 'Automation Report', 'ada-repair' ); ?></h4>
            <p class="ara-text-small"><?php esc_html_e( 'automation_report.json — Pattern groups, fix scope intelligence, repair hints.', 'ada-repair' ); ?></p>
        </div>
        <div class="ara-format-card">
            <span class="dashicons dashicons-media-text" style="font-size:32px;color:var(--ara-text-muted);"></span>
            <h4><?php esc_html_e( 'Human Report', 'ada-repair' ); ?></h4>
            <p class="ara-text-small"><?php esc_html_e( 'report.json — Full audit data with findings, AI analysis, evidence.', 'ada-repair' ); ?></p>
        </div>
        <div class="ara-format-card">
            <span class="dashicons dashicons-clipboard" style="font-size:32px;color:var(--ara-text-muted);"></span>
            <h4><?php esc_html_e( 'Legacy Format', 'ada-repair' ); ?></h4>
            <p class="ara-text-small"><?php esc_html_e( 'Manual audit reports with run_id and criteria_findings.', 'ada-repair' ); ?></p>
        </div>
    </div>

    <form id="ara-import-form" enctype="multipart/form-data">
        <div class="ara-upload-zone" id="ara-drop-zone">
            <span class="dashicons dashicons-cloud-upload" style="font-size:56px;color:var(--ara-primary);"></span>
            <p class="ara-upload-title"><?php esc_html_e( 'Drag & drop your .json file here', 'ada-repair' ); ?></p>
            <p class="ara-text-muted"><?php esc_html_e( 'or click to browse your files', 'ada-repair' ); ?></p>
            <input type="file" name="report_file" id="ara-file-input" accept=".json,application/json" style="display:none;">
            <button type="button" class="ara-btn ara-btn--outline" id="ara-browse-btn">
                <span class="dashicons dashicons-portfolio"></span>
                <?php esc_html_e( 'Choose File', 'ada-repair' ); ?>
            </button>
            <p class="ara-file-name" id="ara-file-name"></p>
        </div>

        <div class="ara-import-actions">
            <button type="submit" class="ara-btn ara-btn--primary ara-btn--lg" id="ara-import-btn" disabled>
                <span class="dashicons dashicons-database-import"></span>
                <?php esc_html_e( 'Import Report', 'ada-repair' ); ?>
            </button>
        </div>
    </form>

    <div id="ara-import-status" class="ara-status-box" style="display:none;"></div>
</div>

<?php if ( ! empty( $runs ) ) : ?>
<div class="ara-card" style="margin-top:24px;">
    <div class="ara-card-header">
        <h2>
            <span class="dashicons dashicons-list-view" style="color:var(--ara-primary);"></span>
            <?php esc_html_e( 'Previous Imports', 'ada-repair' ); ?>
        </h2>
    </div>
    <table class="widefat striped ara-runs-table">
        <thead>
            <tr>
                <th><?php esc_html_e( 'Run ID', 'ada-repair' ); ?></th>
                <th><?php esc_html_e( 'Imported', 'ada-repair' ); ?></th>
                <th><?php esc_html_e( 'Findings', 'ada-repair' ); ?></th>
                <th><?php esc_html_e( 'Format', 'ada-repair' ); ?></th>
                <th><?php esc_html_e( 'Status', 'ada-repair' ); ?></th>
                <th><?php esc_html_e( 'Actions', 'ada-repair' ); ?></th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ( $runs as $run ) :
            $run_label     = get_post_meta( $run->ID, '_ara_run_id', true );
            $total         = get_post_meta( $run->ID, '_ara_total_findings', true );
            $status        = get_post_meta( $run->ID, '_ara_status', true );
            $src_format    = get_post_meta( $run->ID, '_ara_source_format', true );
            $app_meta      = get_post_meta( $run->ID, '_ara_app_metadata', true );
            $app_score     = is_array( $app_meta ) && isset( $app_meta['score'] ) ? $app_meta['score'] : null;
            $has_auto      = get_post_meta( $run->ID, '_ara_has_automation_data', true );
            $auto_stats    = get_post_meta( $run->ID, '_ara_automation_stats', true );
        ?>
            <tr data-run-id="<?php echo esc_attr( $run->ID ); ?>">
                <td>
                    <strong><?php echo esc_html( $run_label ); ?></strong>
                    <?php if ( null !== $app_score ) : ?>
                        <span class="ara-badge ara-badge--score" style="--score-color:<?php echo $app_score >= 80 ? 'var(--ara-success)' : ( $app_score >= 50 ? 'var(--ara-warning)' : 'var(--ara-danger)' ); ?>;"><?php echo intval( $app_score ); ?>/100</span>
                    <?php endif; ?>
                </td>
                <td><?php echo esc_html( get_the_date( 'Y-m-d H:i', $run ) ); ?></td>
                <td><?php echo intval( $total ); ?></td>
                <td>
                    <?php if ( strpos( $src_format, 'automation' ) !== false ) : ?>
                        <span class="ara-badge ara-badge--automation"><?php esc_html_e( 'Automation', 'ada-repair' ); ?></span>
                    <?php elseif ( 'app' === $src_format ) : ?>
                        <span class="ara-badge ara-badge--app"><?php esc_html_e( 'App', 'ada-repair' ); ?></span>
                    <?php else : ?>
                        <span class="ara-badge ara-badge--legacy"><?php esc_html_e( 'Legacy', 'ada-repair' ); ?></span>
                    <?php endif; ?>
                    <?php if ( $has_auto && ! strpos( $src_format, 'automation' ) ) : ?>
                        <span class="ara-badge ara-badge--automation" style="font-size:9px;">+<?php esc_html_e( 'AUTO', 'ada-repair' ); ?></span>
                    <?php endif; ?>
                </td>
                <td><span class="ara-badge ara-badge--<?php echo esc_attr( $status ); ?>"><?php echo esc_html( ucfirst( str_replace( '_', ' ', $status ) ) ); ?></span></td>
                <td class="ara-actions-cell">
                    <?php if ( $has_auto || strpos( $src_format, 'automation' ) !== false ) : ?>
                    <a href="<?php echo esc_url( admin_url( 'admin.php?page=ara-dashboard&tab=patterns&run=' . $run->ID ) ); ?>" class="ara-btn ara-btn--sm ara-btn--primary">
                        <?php esc_html_e( 'Review Patterns →', 'ada-repair' ); ?>
                    </a>
                    <?php else : ?>
                    <a href="<?php echo esc_url( admin_url( 'admin.php?page=ara-findings&run=' . $run->ID ) ); ?>" class="ara-btn ara-btn--sm ara-btn--outline">
                        <?php esc_html_e( 'View', 'ada-repair' ); ?>
                    </a>
                    <?php endif; ?>
                    <button type="button" class="ara-btn ara-btn--sm ara-btn--danger ara-delete-run" data-run="<?php echo esc_attr( $run->ID ); ?>">
                        <?php esc_html_e( 'Delete', 'ada-repair' ); ?>
                    </button>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php endif; ?>
