<?php
/**
 * Tab: History & Rollback — view applied runs, export reports, rollback.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$run_id = isset( $_GET['run'] ) ? absint( $_GET['run'] ) : 0; // phpcs:ignore

// Handle report download.
if ( isset( $_GET['export'] ) && $run_id ) { // phpcs:ignore
    $format = sanitize_key( $_GET['export'] );
    $report = new ARA_Report( $run_id );

    if ( 'json' === $format ) {
        header( 'Content-Type: application/json' );
        header( 'Content-Disposition: attachment; filename="remediation-report-' . $run_id . '.json"' );
        echo $report->to_json(); // phpcs:ignore
        exit;
    } elseif ( 'md' === $format ) {
        header( 'Content-Type: text/markdown' );
        header( 'Content-Disposition: attachment; filename="remediation-report-' . $run_id . '.md"' );
        echo $report->to_markdown(); // phpcs:ignore
        exit;
    }
}

// Get all runs that have been applied or rolled back.
$runs = get_posts( array(
    'post_type'      => 'ada_audit_run',
    'posts_per_page' => 50,
    'orderby'        => 'date',
    'order'          => 'DESC',
) );
?>

<div class="ara-card">
    <h2><?php esc_html_e( 'History & Rollback', 'ada-repair' ); ?></h2>

    <?php if ( empty( $runs ) ) : ?>
        <p><?php esc_html_e( 'No audit runs yet.', 'ada-repair' ); ?></p>
    <?php else : ?>
        <table class="widefat striped ara-history-table">
            <thead>
                <tr>
                    <th><?php esc_html_e( 'Run ID', 'ada-repair' ); ?></th>
                    <th><?php esc_html_e( 'Status', 'ada-repair' ); ?></th>
                    <th><?php esc_html_e( 'Findings', 'ada-repair' ); ?></th>
                    <th><?php esc_html_e( 'Applied', 'ada-repair' ); ?></th>
                    <th><?php esc_html_e( 'Files', 'ada-repair' ); ?></th>
                    <th><?php esc_html_e( 'Actions', 'ada-repair' ); ?></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ( $runs as $run ) :
                $label      = get_post_meta( $run->ID, '_ara_run_id', true );
                $status     = get_post_meta( $run->ID, '_ara_status', true );
                $total      = get_post_meta( $run->ID, '_ara_total_findings', true );
                $applied_at = get_post_meta( $run->ID, '_ara_applied_at', true );
                $files      = get_post_meta( $run->ID, '_ara_applied_files', true );
                $rollback   = new ARA_Rollback( $run->ID );
                $can_rollback = $rollback->has_snapshot() && 'applied' === $status;
            ?>
                <tr>
                    <td><strong><?php echo esc_html( $label ); ?></strong></td>
                    <td>
                        <span class="ara-badge ara-badge--<?php echo esc_attr( $status ); ?>">
                            <?php echo esc_html( ucfirst( str_replace( '_', ' ', $status ) ) ); ?>
                        </span>
                    </td>
                    <td><?php echo intval( $total ); ?></td>
                    <td><?php echo $applied_at ? esc_html( $applied_at ) : '&mdash;'; ?></td>
                    <td>
                        <?php if ( is_array( $files ) ) : ?>
                            <?php echo esc_html( implode( ', ', $files ) ); ?>
                        <?php else : ?>
                            &mdash;
                        <?php endif; ?>
                    </td>
                    <td class="ara-actions-cell">
                        <?php if ( $can_rollback ) : ?>
                            <button type="button" class="button button-small ara-rollback-btn" data-run="<?php echo esc_attr( $run->ID ); ?>">
                                <span class="dashicons dashicons-undo" style="margin-top:3px;"></span>
                                <?php esc_html_e( 'Rollback', 'ada-repair' ); ?>
                            </button>
                        <?php endif; ?>

                        <a href="<?php echo esc_url( admin_url( 'admin.php?page=ara-history&run=' . $run->ID . '&export=json' ) ); ?>"
                           class="button button-small" title="<?php esc_attr_e( 'Download JSON report', 'ada-repair' ); ?>">
                            <?php esc_html_e( 'JSON', 'ada-repair' ); ?>
                        </a>
                        <a href="<?php echo esc_url( admin_url( 'admin.php?page=ara-history&run=' . $run->ID . '&export=md' ) ); ?>"
                           class="button button-small" title="<?php esc_attr_e( 'Download Markdown report', 'ada-repair' ); ?>">
                            <?php esc_html_e( 'MD', 'ada-repair' ); ?>
                        </a>

                        <a href="<?php echo esc_url( admin_url( 'admin.php?page=ara-findings&run=' . $run->ID ) ); ?>"
                           class="button button-small">
                            <?php esc_html_e( 'View', 'ada-repair' ); ?>
                        </a>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>

<div id="ara-rollback-status" class="ara-status-box" style="display:none;"></div>
