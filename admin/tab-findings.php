<?php
/**
 * Tab: Findings — browse imported findings grouped by WCAG criterion and page.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$run_id = isset( $_GET['run'] ) ? absint( $_GET['run'] ) : 0; // phpcs:ignore

// If no run selected, show picker.
if ( ! $run_id ) {
    $runs = get_posts( array(
        'post_type'      => 'ada_audit_run',
        'posts_per_page' => 50,
        'orderby'        => 'date',
        'order'          => 'DESC',
    ) );

    if ( empty( $runs ) ) {
        echo '<div class="ara-card"><p>' . esc_html__( 'No audit runs imported yet. Import a report first.', 'ada-repair' ) . '</p></div>';
        return;
    }

    echo '<div class="ara-card"><h2>' . esc_html__( 'Select an Audit Run', 'ada-repair' ) . '</h2><ul>';
    foreach ( $runs as $run ) {
        $label = get_post_meta( $run->ID, '_ara_run_id', true );
        $total = get_post_meta( $run->ID, '_ara_total_findings', true );
        printf(
            '<li><a href="%s"><strong>%s</strong> — %d findings</a></li>',
            esc_url( admin_url( 'admin.php?page=ara-findings&run=' . $run->ID ) ),
            esc_html( $label ),
            intval( $total )
        );
    }
    echo '</ul></div>';
    return;
}

// Validate run.
if ( 'ada_audit_run' !== get_post_type( $run_id ) ) {
    echo '<div class="notice notice-error"><p>' . esc_html__( 'Invalid audit run.', 'ada-repair' ) . '</p></div>';
    return;
}

$run_label   = get_post_meta( $run_id, '_ara_run_id', true );
$findings    = get_post_meta( $run_id, '_ara_findings', true );
$site_url    = get_post_meta( $run_id, '_ara_site_url', true );
$status      = get_post_meta( $run_id, '_ara_status', true );
$total       = get_post_meta( $run_id, '_ara_total_findings', true );
$src_format  = get_post_meta( $run_id, '_ara_source_format', true );
$app_meta    = get_post_meta( $run_id, '_ara_app_metadata', true );
$app_summary = get_post_meta( $run_id, '_ara_app_summary', true );
$ai_report   = get_post_meta( $run_id, '_ara_ai_report', true );
$ai_remeds   = get_post_meta( $run_id, '_ara_ai_remediations', true );

// WCAG criterion labels.
$criterion_labels = array(
    '1.1.1'  => 'Non-text Content',
    '1.3.1'  => 'Info and Relationships',
    '1.4.10' => 'Reflow',
    '1.4.11' => 'Non-text Contrast',
    '2.1.1'  => 'Keyboard',
    '2.2.2'  => 'Pause, Stop, Hide',
    '2.4.3'  => 'Focus Order',
    '3.3.1'  => 'Error Identification',
    '3.3.3'  => 'Error Suggestion',
    '4.1.2'  => 'Name, Role, Value',
);
?>

<div class="ara-card">
    <div class="ara-card-header">
        <h2>
            <?php echo esc_html( $run_label ); ?>
            <span class="ara-badge ara-badge--<?php echo esc_attr( $status ); ?>"><?php echo esc_html( ucfirst( str_replace( '_', ' ', $status ) ) ); ?></span>
        </h2>
        <p class="description">
            <?php echo esc_html( $site_url ); ?> &mdash;
            <?php echo intval( $total ); ?> <?php esc_html_e( 'findings across', 'ada-repair' ); ?>
            <?php echo is_array( $findings ) ? count( $findings ) : 0; ?> <?php esc_html_e( 'WCAG criteria', 'ada-repair' ); ?>
        </p>
    </div>

    <?php if ( 'imported' === $status && ARA_Security::has_api_key() ) : ?>
        <p>
            <button type="button" class="button button-primary ara-generate-plan" data-run="<?php echo esc_attr( $run_id ); ?>">
                <span class="dashicons dashicons-lightbulb" style="margin-top:4px;margin-right:4px;"></span>
                <?php esc_html_e( 'Generate Fix Plan', 'ada-repair' ); ?>
            </button>
        </p>
    <?php elseif ( 'imported' === $status && ! ARA_Security::has_api_key() ) : ?>
        <p class="description">
            <em><?php esc_html_e( 'Configure an API key in Settings to generate a fix plan.', 'ada-repair' ); ?></em>
        </p>
    <?php elseif ( in_array( $status, array( 'planned', 'applied' ), true ) ) : ?>
        <p>
            <a href="<?php echo esc_url( admin_url( 'admin.php?page=ara-dashboard&tab=plan&run=' . $run_id ) ); ?>" class="button button-primary">
                <?php esc_html_e( 'View Fix Plan →', 'ada-repair' ); ?>
            </a>
        </p>
    <?php endif; ?>
</div>

<?php
/* ── App Metadata Card (v3.1) ─────────────────────────────────── */
if ( 'app' === $src_format && ( ! empty( $app_summary ) || ! empty( $app_meta ) ) ) :
    $score = is_array( $app_meta ) && isset( $app_meta['score'] ) ? (int) $app_meta['score'] : null;
    $sev_breakdown = is_array( $app_summary ) && isset( $app_summary['severity_breakdown'] ) ? $app_summary['severity_breakdown'] : null;
?>
<div class="ara-card" style="margin-top:16px;border-left:4px solid #1967d2;">
    <h3>
        <span class="dashicons dashicons-desktop" style="color:#1967d2;margin-right:4px;"></span>
        <?php esc_html_e( 'ADA-CEO App Report Data', 'ada-repair' ); ?>
        <?php if ( ! empty( $app_meta['schema_version'] ) ) : ?>
            <span class="ara-count">v<?php echo esc_html( $app_meta['schema_version'] ); ?></span>
        <?php endif; ?>
    </h3>
    <div class="ara-stats-row">
        <?php if ( null !== $score ) : ?>
        <div class="ara-stat">
            <span class="ara-stat-number" style="color:<?php echo $score >= 80 ? '#46b450' : ( $score >= 50 ? '#ffb300' : '#dc3232' ); ?>;"><?php echo intval( $score ); ?></span>
            <span class="ara-stat-label"><?php esc_html_e( 'Audit Score', 'ada-repair' ); ?></span>
        </div>
        <?php endif; ?>
        <?php if ( $sev_breakdown ) : ?>
        <div class="ara-stat">
            <span class="ara-stat-number" style="color:#dc3232;"><?php echo intval( isset( $sev_breakdown['critical'] ) ? $sev_breakdown['critical'] : 0 ); ?></span>
            <span class="ara-stat-label"><?php esc_html_e( 'Critical', 'ada-repair' ); ?></span>
        </div>
        <div class="ara-stat">
            <span class="ara-stat-number" style="color:#ffb300;"><?php echo intval( isset( $sev_breakdown['major'] ) ? $sev_breakdown['major'] : ( isset( $sev_breakdown['high'] ) ? $sev_breakdown['high'] : 0 ) ); ?></span>
            <span class="ara-stat-label"><?php esc_html_e( 'Major / High', 'ada-repair' ); ?></span>
        </div>
        <div class="ara-stat">
            <span class="ara-stat-number" style="color:#f57f17;"><?php echo intval( isset( $sev_breakdown['minor'] ) ? $sev_breakdown['minor'] : ( isset( $sev_breakdown['medium'] ) ? $sev_breakdown['medium'] : 0 ) ); ?></span>
            <span class="ara-stat-label"><?php esc_html_e( 'Minor / Medium', 'ada-repair' ); ?></span>
        </div>
        <div class="ara-stat">
            <span class="ara-stat-number" style="color:#1565c0;"><?php echo intval( isset( $sev_breakdown['info'] ) ? $sev_breakdown['info'] : ( isset( $sev_breakdown['low'] ) ? $sev_breakdown['low'] : 0 ) ); ?></span>
            <span class="ara-stat-label"><?php esc_html_e( 'Info / Low', 'ada-repair' ); ?></span>
        </div>
        <?php endif; ?>
        <?php if ( ! empty( $ai_remeds ) ) : ?>
        <div class="ara-stat">
            <span class="ara-stat-number" style="color:#1967d2;"><?php echo count( $ai_remeds ); ?></span>
            <span class="ara-stat-label"><?php esc_html_e( 'AI Remediations', 'ada-repair' ); ?></span>
        </div>
        <?php endif; ?>
    </div>
    <?php if ( ! empty( $app_meta['ai_model'] ) ) : ?>
    <p class="description" style="margin-top:8px;">
        <?php printf(
            esc_html__( 'AI model: %1$s | Tokens: %2$s | Duration: %3$ds', 'ada-repair' ),
            esc_html( $app_meta['ai_model'] ),
            number_format( isset( $app_meta['ai_tokens'] ) ? $app_meta['ai_tokens'] : 0 ),
            intval( isset( $app_meta['ai_duration'] ) ? $app_meta['ai_duration'] : 0 )
        ); ?>
    </p>
    <?php endif; ?>
</div>
<?php endif; ?>

<?php if ( ! empty( $ai_report ) ) : ?>
<div class="ara-card" style="margin-top:16px;">
    <details>
        <summary style="cursor:pointer;font-weight:600;font-size:14px;">
            <span class="dashicons dashicons-format-aside" style="margin-right:4px;"></span>
            <?php esc_html_e( 'AI Narrative Report (from desktop app)', 'ada-repair' ); ?>
        </summary>
        <div style="margin-top:12px;padding:16px;background:#f6f7f7;border-radius:4px;font-size:13px;line-height:1.7;white-space:pre-wrap;max-height:500px;overflow-y:auto;">
            <?php echo wp_kses_post( nl2br( esc_html( $ai_report ) ) ); ?>
        </div>
    </details>
</div>
<?php endif; ?>

<div id="ara-plan-status" class="ara-status-box" style="display:none;"></div>

<?php if ( is_array( $findings ) && ! empty( $findings ) ) : ?>
    <?php foreach ( $findings as $criterion => $items ) :
        $label = isset( $criterion_labels[ $criterion ] ) ? $criterion_labels[ $criterion ] : $criterion;
    ?>
    <div class="ara-card ara-findings-group" style="margin-top:16px;">
        <h3>
            <span class="ara-criterion-badge"><?php echo esc_html( $criterion ); ?></span>
            <?php echo esc_html( $label ); ?>
            <span class="ara-count">(<?php echo count( $items ); ?>)</span>
        </h3>

        <table class="widefat striped">
            <thead>
                <tr>
                    <th><?php esc_html_e( 'Severity', 'ada-repair' ); ?></th>
                    <th><?php esc_html_e( 'Page', 'ada-repair' ); ?></th>
                    <th><?php esc_html_e( 'Selector', 'ada-repair' ); ?></th>
                    <th><?php esc_html_e( 'Description', 'ada-repair' ); ?></th>
                    <th><?php esc_html_e( 'Confidence', 'ada-repair' ); ?></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ( $items as $f ) : ?>
                <tr>
                    <td>
                        <span class="ara-severity ara-severity--<?php echo esc_attr( strtolower( $f['severity'] ) ); ?>">
                            <?php echo esc_html( ucfirst( $f['severity'] ) ); ?>
                        </span>
                    </td>
                    <td class="ara-truncate" title="<?php echo esc_attr( $f['page_url'] ); ?>">
                        <?php echo esc_html( wp_parse_url( $f['page_url'], PHP_URL_PATH ) ?: '/' ); ?>
                    </td>
                    <td><code class="ara-selector"><?php echo esc_html( $f['selector'] ); ?></code></td>
                    <td><?php echo esc_html( $f['description'] ); ?></td>
                    <td><?php echo esc_html( round( (float) $f['confidence'] * 100 ) . '%' ); ?></td>
                </tr>
                <?php if ( ! empty( $f['evidence'] ) ) : ?>
                <tr class="ara-evidence-row">
                    <td colspan="5">
                        <details>
                            <summary><?php esc_html_e( 'Evidence', 'ada-repair' ); ?></summary>
                            <pre class="ara-evidence"><?php echo esc_html( $f['evidence'] ); ?></pre>
                        </details>
                    </td>
                </tr>
                <?php endif; ?>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endforeach; ?>
<?php endif; ?>
