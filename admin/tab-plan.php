<?php
/**
 * Tab: Fix Plan — Step 3 of the wizard.
 * Scope-organized layout: Theme → Component → Plugin → Instance priority.
 * Code preview, diff view, repair hints, pattern awareness.
 * v3.1 — Dual-report architecture with automation data.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$run_id = isset( $_GET['run'] ) ? absint( $_GET['run'] ) : 0; // phpcs:ignore

if ( ! $run_id ) {
    $runs = get_posts( array(
        'post_type'      => 'ada_audit_run',
        'posts_per_page' => 50,
        'orderby'        => 'date',
        'order'          => 'DESC',
        'meta_query'     => array(
            array( 'key' => '_ara_fix_plan', 'compare' => 'EXISTS' ),
        ),
    ) );

    if ( empty( $runs ) ) {
        echo '<div class="ara-card"><p>' . esc_html__( 'No fix plans generated yet. Review patterns and generate a plan from Step 2.', 'ada-repair' ) . '</p></div>';
        return;
    }

    echo '<div class="ara-card"><h2>' . esc_html__( 'Select a Run with a Fix Plan', 'ada-repair' ) . '</h2>';
    echo '<div class="ara-run-grid">';
    foreach ( $runs as $run ) {
        $label    = get_post_meta( $run->ID, '_ara_run_id', true );
        $has_auto = get_post_meta( $run->ID, '_ara_has_automation_data', true );
        printf(
            '<a href="%s" class="ara-run-card"><strong>%s</strong>%s</a>',
            esc_url( admin_url( 'admin.php?page=ara-dashboard&tab=plan&run=' . $run->ID ) ),
            esc_html( $label ),
            $has_auto ? '<span class="ara-badge ara-badge--automation">Automation</span>' : ''
        );
    }
    echo '</div></div>';
    return;
}

$plan = get_post_meta( $run_id, '_ara_fix_plan', true );
if ( empty( $plan ) ) {
    echo '<div class="ara-card"><p>' . esc_html__( 'No plan exists for this run. Go to Step 2 to review patterns and generate a plan.', 'ada-repair' ) . '</p></div>';
    return;
}

$run_label      = get_post_meta( $run_id, '_ara_run_id', true );
$status         = get_post_meta( $run_id, '_ara_status', true );
$has_auto       = get_post_meta( $run_id, '_ara_has_automation_data', true );
$risk           = isset( $plan['risk_summary'] ) ? $plan['risk_summary'] : array( 'low' => 0, 'medium' => 0, 'high' => 0 );
$scope_summary  = isset( $plan['scope_summary'] ) ? $plan['scope_summary'] : array();
$strategy       = isset( $plan['strategy_summary'] ) ? $plan['strategy_summary'] : array();
$content_manual = isset( $plan['content_manual'] ) ? $plan['content_manual'] : array();
$pattern_score  = isset( $plan['pattern_weighted_score'] ) ? $plan['pattern_weighted_score'] : null;
$repair_hints   = get_post_meta( $run_id, '_ara_repair_hints', true );
$fix_scopes     = get_post_meta( $run_id, '_ara_fix_scope_recommendations', true );
$decisions      = get_post_meta( $run_id, '_ara_pattern_decisions', true );

// Organize fixes by scope priority: theme → component → plugin → instance.
$scope_order  = array( 'theme' => 1, 'GLOBAL' => 1, 'component' => 2, 'TEMPLATE' => 2, 'plugin' => 3, 'instance' => 4, 'INSTANCE' => 4 );
$scope_groups = array(
    'theme'     => array( 'label' => __( 'Theme-Level Fixes', 'ada-repair' ), 'icon' => 'dashicons-admin-appearance', 'desc' => __( 'Applied globally via child theme — fixes all occurrences site-wide.', 'ada-repair' ), 'color' => 'var(--ara-primary)', 'fixes' => array() ),
    'component' => array( 'label' => __( 'Component-Level Fixes', 'ada-repair' ), 'icon' => 'dashicons-layout', 'desc' => __( 'Targeted at specific UI components (nav, footer, etc).', 'ada-repair' ), 'color' => 'var(--ara-warning)', 'fixes' => array() ),
    'plugin'    => array( 'label' => __( 'Plugin-Specific Fixes', 'ada-repair' ), 'icon' => 'dashicons-admin-plugins', 'desc' => __( 'Addresses issues from third-party plugin output.', 'ada-repair' ), 'color' => '#9333ea', 'fixes' => array() ),
    'instance'  => array( 'label' => __( 'Instance-Level Fixes', 'ada-repair' ), 'icon' => 'dashicons-editor-code', 'desc' => __( 'Individual element fixes — content-specific patches.', 'ada-repair' ), 'color' => 'var(--ara-text-muted)', 'fixes' => array() ),
);

// Sort all fixes into scope groups.
$all_fix_types = array( 'css', 'js', 'php' );
foreach ( $all_fix_types as $type_key ) {
    $type_fixes = isset( $plan['by_type'][ $type_key ] ) ? $plan['by_type'][ $type_key ] : array();
    foreach ( $type_fixes as $fix ) {
        $fix['_type'] = $type_key;
        $fix_scope = isset( $fix['scope'] ) ? strtolower( $fix['scope'] ) : 'instance';
        // Map legacy GLOBAL/TEMPLATE/INSTANCE to new scope names.
        if ( in_array( $fix_scope, array( 'global' ), true ) ) $fix_scope = 'theme';
        if ( in_array( $fix_scope, array( 'template' ), true ) ) $fix_scope = 'component';
        if ( ! isset( $scope_groups[ $fix_scope ] ) ) $fix_scope = 'instance';
        $scope_groups[ $fix_scope ]['fixes'][] = $fix;
    }
}
?>

<!-- ── Step 3 Header ─────────────────────────────────────────── -->
<div class="ara-card ara-card--branded">
    <div class="ara-card-header">
        <h2>
            <span class="dashicons dashicons-lightbulb" style="color:var(--ara-primary);"></span>
            <?php esc_html_e( 'Step 3: Fix Plan', 'ada-repair' ); ?>
            &mdash; <?php echo esc_html( $run_label ); ?>
            <span class="ara-badge ara-badge--<?php echo esc_attr( $status ); ?>"><?php echo esc_html( ucfirst( str_replace( '_', ' ', $status ) ) ); ?></span>
        </h2>
        <p class="ara-text-muted">
            <?php esc_html_e( 'Fixes are organized by scope priority. Theme-level fixes are applied first for maximum coverage, then component, plugin, and instance-level fixes.', 'ada-repair' ); ?>
        </p>
    </div>

    <!-- Stats Row -->
    <div class="ara-stats-row">
        <div class="ara-stat">
            <span class="ara-stat-number"><?php echo intval( $plan['total_fixes'] ); ?></span>
            <span class="ara-stat-label"><?php esc_html_e( 'Total Fixes', 'ada-repair' ); ?></span>
        </div>
        <div class="ara-stat">
            <span class="ara-stat-number" style="color:var(--ara-success);"><?php echo intval( $plan['accepted_count'] ); ?></span>
            <span class="ara-stat-label"><?php esc_html_e( 'Accepted', 'ada-repair' ); ?></span>
        </div>
        <div class="ara-stat">
            <span class="ara-stat-number" style="color:var(--ara-warning);"><?php echo intval( $plan['deferred_count'] ); ?></span>
            <span class="ara-stat-label"><?php esc_html_e( 'Deferred', 'ada-repair' ); ?></span>
        </div>
        <div class="ara-stat">
            <span class="ara-stat-number"><?php echo number_format( (float) $plan['threshold_used'] * 100 ) . '%'; ?></span>
            <span class="ara-stat-label"><?php esc_html_e( 'Threshold', 'ada-repair' ); ?></span>
        </div>
    </div>

    <!-- Risk Bar -->
    <div class="ara-risk-bar">
        <span class="ara-risk ara-risk--low"><?php echo intval( $risk['low'] ); ?> low</span>
        <span class="ara-risk ara-risk--medium"><?php echo intval( $risk['medium'] ); ?> med</span>
        <span class="ara-risk ara-risk--high"><?php echo intval( $risk['high'] ); ?> high</span>
    </div>
</div>

<?php
/* ══════════════════════════════════════════════════════════════
   PATTERN-WEIGHTED ANALYSIS
   ══════════════════════════════════════════════════════════════ */
if ( $pattern_score ) : ?>
<div class="ara-card ara-card--pattern-analysis">
    <h3>
        <span class="dashicons dashicons-chart-bar" style="color:var(--ara-primary);"></span>
        <?php esc_html_e( 'Pattern-Weighted Analysis', 'ada-repair' ); ?>
    </h3>
    <div class="ara-stats-row">
        <div class="ara-stat">
            <span class="ara-stat-number" style="color:<?php echo intval( $pattern_score['weighted_score'] ) >= 80 ? 'var(--ara-success)' : ( intval( $pattern_score['weighted_score'] ) >= 50 ? 'var(--ara-warning)' : 'var(--ara-danger)' ); ?>;"><?php echo intval( $pattern_score['weighted_score'] ); ?></span>
            <span class="ara-stat-label"><?php esc_html_e( 'Weighted Score', 'ada-repair' ); ?></span>
        </div>
        <div class="ara-stat">
            <span class="ara-stat-number"><?php echo intval( $pattern_score['structural_patterns'] ); ?></span>
            <span class="ara-stat-label"><?php esc_html_e( 'Structural Patterns', 'ada-repair' ); ?></span>
        </div>
        <div class="ara-stat">
            <span class="ara-stat-number"><?php echo intval( $pattern_score['findings_in_clusters'] ); ?></span>
            <span class="ara-stat-label"><?php esc_html_e( 'Clustered Findings', 'ada-repair' ); ?></span>
        </div>
        <div class="ara-stat">
            <span class="ara-stat-number"><?php echo intval( $pattern_score['instance_findings'] ); ?></span>
            <span class="ara-stat-label"><?php esc_html_e( 'Instance Findings', 'ada-repair' ); ?></span>
        </div>
    </div>
    <p class="ara-text-muted" style="margin-top:8px;font-style:italic;">
        <?php echo esc_html( $pattern_score['explanation'] ); ?>
    </p>
</div>
<?php endif; ?>

<?php
/* ══════════════════════════════════════════════════════════════
   SCOPE-ORGANIZED FIX SECTIONS
   Theme → Component → Plugin → Instance
   ══════════════════════════════════════════════════════════════ */
$type_icons = array( 'css' => 'dashicons-art', 'js' => 'dashicons-editor-code', 'php' => 'dashicons-wordpress' );
$type_labels = array( 'css' => 'CSS', 'js' => 'JS', 'php' => 'PHP' );

foreach ( $scope_groups as $scope_key => $scope_info ) :
    if ( empty( $scope_info['fixes'] ) ) continue;
?>
<div class="ara-card ara-scope-section" style="margin-top:16px;border-left:4px solid <?php echo esc_attr( $scope_info['color'] ); ?>;">
    <h3>
        <span class="dashicons <?php echo esc_attr( $scope_info['icon'] ); ?>" style="color:<?php echo esc_attr( $scope_info['color'] ); ?>;"></span>
        <?php echo esc_html( $scope_info['label'] ); ?>
        <span class="ara-count">(<?php echo count( $scope_info['fixes'] ); ?>)</span>
    </h3>
    <p class="ara-text-muted"><?php echo esc_html( $scope_info['desc'] ); ?></p>

    <?php foreach ( $scope_info['fixes'] as $fix ) :
        $fix_type = $fix['_type'];
        $source_label = ucfirst( $fix['source'] ?? 'ai' );
        if ( 'app_ai_remediation' === ( $fix['source'] ?? '' ) ) $source_label = 'App AI';
        elseif ( 'auditor_pattern' === ( $fix['source'] ?? '' ) ) $source_label = 'Pattern';
    ?>
    <div class="ara-fix-card">
        <div class="ara-fix-header">
            <strong><?php echo esc_html( $fix['finding_id'] ?? '' ); ?></strong>
            <span class="ara-badge ara-badge--type-<?php echo esc_attr( $fix_type ); ?>"><?php echo esc_html( $type_labels[ $fix_type ] ?? strtoupper( $fix_type ) ); ?></span>
            <span class="ara-risk ara-risk--<?php echo esc_attr( $fix['risk'] ); ?>"><?php echo esc_html( ucfirst( $fix['risk'] ) ); ?></span>
            <span class="ara-source ara-source--<?php echo esc_attr( sanitize_title( $fix['source'] ?? 'ai' ) ); ?>"><?php echo esc_html( $source_label ); ?></span>
            <?php if ( ! empty( $fix['approval_mode'] ) ) : ?>
            <span class="ara-badge ara-badge--mode-<?php echo esc_attr( $fix['approval_mode'] ); ?>"><?php echo esc_html( ucfirst( $fix['approval_mode'] ) ); ?></span>
            <?php endif; ?>
            <span class="ara-confidence"><?php echo esc_html( round( (float) $fix['confidence'] * 100 ) . '%' ); ?></span>
            <?php if ( ! empty( $fix['estimated_coverage'] ) ) : ?>
            <span class="ara-coverage-badge"><?php printf( esc_html__( 'Covers %d findings', 'ada-repair' ), intval( $fix['estimated_coverage'] ) ); ?></span>
            <?php endif; ?>
        </div>
        <p class="ara-fix-desc"><?php echo esc_html( $fix['description'] ); ?></p>

        <!-- Target File Display -->
        <?php if ( ! empty( $fix['target_file'] ) ) : ?>
        <p class="ara-target-file">
            <span class="dashicons dashicons-media-code"></span>
            <strong><?php esc_html_e( 'Target:', 'ada-repair' ); ?></strong>
            <code><?php echo esc_html( $fix['target_file'] ); ?></code>
        </p>
        <?php endif; ?>

        <!-- Code Preview with syntax highlighting hint -->
        <details class="ara-code-details">
            <summary>
                <span class="dashicons <?php echo esc_attr( $type_icons[ $fix_type ] ?? 'dashicons-editor-code' ); ?>"></span>
                <?php esc_html_e( 'View Code', 'ada-repair' ); ?>
                <span class="ara-text-muted">(<?php echo esc_html( strlen( $fix['code'] ) ); ?> bytes)</span>
            </summary>
            <pre class="ara-code-preview ara-code--<?php echo esc_attr( $fix_type ); ?>"><code><?php echo esc_html( $fix['code'] ); ?></code></pre>
        </details>
    </div>
    <?php endforeach; ?>
</div>
<?php endforeach; ?>

<?php
/* ── Content-Level Manual Review ─────────────────────────────── */
if ( ! empty( $content_manual ) ) :
?>
<div class="ara-card" style="margin-top:16px;">
    <h3>
        <span class="dashicons dashicons-admin-users" style="color:var(--ara-warning);"></span>
        <?php esc_html_e( 'Manual Review Required', 'ada-repair' ); ?>
        <span class="ara-count">(<?php echo count( $content_manual ); ?>)</span>
    </h3>
    <p class="ara-text-muted"><?php esc_html_e( 'These findings require human judgment and cannot be auto-repaired (e.g., image alt text, content decisions).', 'ada-repair' ); ?></p>

    <table class="widefat striped">
        <thead>
            <tr>
                <th><?php esc_html_e( 'Finding', 'ada-repair' ); ?></th>
                <th><?php esc_html_e( 'Criterion', 'ada-repair' ); ?></th>
                <th><?php esc_html_e( 'Reason', 'ada-repair' ); ?></th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ( $content_manual as $cm ) : ?>
            <tr>
                <td><?php echo esc_html( $cm['finding_id'] ); ?></td>
                <td><span class="ara-criterion-badge"><?php echo esc_html( $cm['criterion'] ?? '' ); ?></span></td>
                <td><?php echo esc_html( $cm['reason'] ); ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php endif; ?>

<?php
/* ── Deferred Fixes ──────────────────────────────────────────── */
if ( ! empty( $plan['deferred'] ) ) :
?>
<div class="ara-card" style="margin-top:16px;">
    <h3>
        <span class="dashicons dashicons-warning" style="color:var(--ara-warning);"></span>
        <?php esc_html_e( 'Deferred Fixes', 'ada-repair' ); ?>
        <span class="ara-count">(<?php echo count( $plan['deferred'] ); ?>)</span>
    </h3>
    <p class="ara-text-muted"><?php esc_html_e( 'Below confidence threshold — excluded from the automated plan.', 'ada-repair' ); ?></p>

    <table class="widefat striped">
        <thead>
            <tr>
                <th><?php esc_html_e( 'Finding', 'ada-repair' ); ?></th>
                <th><?php esc_html_e( 'Type', 'ada-repair' ); ?></th>
                <th><?php esc_html_e( 'Confidence', 'ada-repair' ); ?></th>
                <th><?php esc_html_e( 'Reason', 'ada-repair' ); ?></th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ( $plan['deferred'] as $d ) : ?>
            <tr>
                <td><?php echo esc_html( $d['finding_id'] ?? '' ); ?></td>
                <td><span class="ara-badge ara-badge--type-<?php echo esc_attr( $d['fix_type'] ); ?>"><?php echo esc_html( strtoupper( $d['fix_type'] ) ); ?></span></td>
                <td><?php echo esc_html( round( (float) $d['confidence'] * 100 ) . '%' ); ?></td>
                <td><?php echo esc_html( $d['defer_reason'] ); ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php endif; ?>

<!-- ── Wizard Navigation ─────────────────────────────────────── -->
<div class="ara-card" style="margin-top:24px;">
    <div class="ara-wizard-actions">
        <a href="<?php echo esc_url( admin_url( 'admin.php?page=ara-dashboard&tab=patterns&run=' . $run_id ) ); ?>" class="ara-btn ara-btn--outline">
            <span class="dashicons dashicons-arrow-left-alt"></span>
            <?php esc_html_e( 'Back to Patterns', 'ada-repair' ); ?>
        </a>
        <?php if ( 'planned' === $status ) : ?>
        <a href="<?php echo esc_url( admin_url( 'admin.php?page=ara-dashboard&tab=preview&run=' . $run_id ) ); ?>" class="ara-btn ara-btn--primary ara-btn--lg">
            <span class="dashicons dashicons-visibility"></span>
            <?php esc_html_e( 'Preview & Apply Fixes →', 'ada-repair' ); ?>
        </a>
        <?php endif; ?>
    </div>
</div>
