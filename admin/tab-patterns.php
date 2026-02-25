<?php
/**
 * Tab: Review Patterns — Step 2 of the wizard.
 * Display grouped findings by component, severity, scope.
 * User can approve, skip, or override scope per group.
 * v3.1 — Pattern-aware grouping from automation report.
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

    echo '<div class="ara-card"><h2>' . esc_html__( 'Select an Audit Run', 'ada-repair' ) . '</h2>';
    echo '<div class="ara-run-grid">';
    foreach ( $runs as $run ) {
        $label    = get_post_meta( $run->ID, '_ara_run_id', true );
        $total    = get_post_meta( $run->ID, '_ara_total_findings', true );
        $has_auto = get_post_meta( $run->ID, '_ara_has_automation_data', true );
        $auto_stats = get_post_meta( $run->ID, '_ara_automation_stats', true );
        printf(
            '<a href="%s" class="ara-run-card"><strong>%s</strong><span class="ara-text-muted">%d findings</span>%s</a>',
            esc_url( admin_url( 'admin.php?page=ara-dashboard&tab=patterns&run=' . $run->ID ) ),
            esc_html( $label ),
            intval( $total ),
            $has_auto ? '<span class="ara-badge ara-badge--automation">Automation Data</span>' : ''
        );
    }
    echo '</div></div>';
    return;
}

// Validate run.
if ( 'ada_audit_run' !== get_post_type( $run_id ) ) {
    echo '<div class="ara-alert ara-alert--danger"><span class="dashicons dashicons-warning"></span>' . esc_html__( 'Invalid audit run.', 'ada-repair' ) . '</div>';
    return;
}

$run_label       = get_post_meta( $run_id, '_ara_run_id', true );
$status          = get_post_meta( $run_id, '_ara_status', true );
$has_auto        = get_post_meta( $run_id, '_ara_has_automation_data', true );
$pattern_groups  = get_post_meta( $run_id, '_ara_automation_pattern_groups', true );
$fix_scopes      = get_post_meta( $run_id, '_ara_fix_scope_recommendations', true );
$repair_hints    = get_post_meta( $run_id, '_ara_repair_hints', true );
$recurrence      = get_post_meta( $run_id, '_ara_recurrence_intelligence', true );
$auto_stats      = get_post_meta( $run_id, '_ara_automation_stats', true );
$app_meta        = get_post_meta( $run_id, '_ara_app_metadata', true );
$app_score       = is_array( $app_meta ) && isset( $app_meta['score'] ) ? (int) $app_meta['score'] : null;

// Also load pattern clusters from v3.0 format (fallback).
$pattern_clusters = get_post_meta( $run_id, '_ara_pattern_clusters', true );

// Build scope lookup by pattern_id.
$scope_lookup = array();
if ( ! empty( $fix_scopes ) && is_array( $fix_scopes ) ) {
    foreach ( $fix_scopes as $rec ) {
        $scope_lookup[ $rec['pattern_id'] ] = $rec;
    }
}

// Build repair hint lookup by pattern_id.
$hint_lookup = array();
if ( ! empty( $repair_hints ) && is_array( $repair_hints ) ) {
    foreach ( $repair_hints as $hint ) {
        $hint_lookup[ $hint['pattern_id'] ] = $hint;
    }
}

// Load saved pattern decisions (approve/skip/override).
$decisions = get_post_meta( $run_id, '_ara_pattern_decisions', true );
if ( ! is_array( $decisions ) ) $decisions = array();

// Determine if we have automation pattern groups or only v3.0 clusters.
$use_automation = ! empty( $pattern_groups ) && is_array( $pattern_groups );
$patterns = $use_automation ? $pattern_groups : ( ! empty( $pattern_clusters ) ? $pattern_clusters : array() );
?>

<!-- ── Summary Card ──────────────────────────────────────────── -->
<div class="ara-card ara-card--branded">
    <div class="ara-card-header">
        <h2>
            <span class="dashicons dashicons-networking" style="color:var(--ara-primary);"></span>
            <?php esc_html_e( 'Step 2: Review Patterns', 'ada-repair' ); ?>
            &mdash; <?php echo esc_html( $run_label ); ?>
        </h2>
        <p class="ara-text-muted">
            <?php esc_html_e( 'Review grouped accessibility issues. Approve patterns for automated repair, skip those you want to handle manually, or override the scope recommendation.', 'ada-repair' ); ?>
        </p>
    </div>

    <?php if ( $app_score !== null || ! empty( $auto_stats ) ) : ?>
    <div class="ara-stats-row">
        <?php if ( null !== $app_score ) : ?>
        <div class="ara-stat">
            <span class="ara-stat-number" style="color:<?php echo $app_score >= 80 ? 'var(--ara-success)' : ( $app_score >= 50 ? 'var(--ara-warning)' : 'var(--ara-danger)' ); ?>;"><?php echo intval( $app_score ); ?></span>
            <span class="ara-stat-label"><?php esc_html_e( 'Audit Score', 'ada-repair' ); ?></span>
        </div>
        <?php endif; ?>
        <?php if ( is_array( $auto_stats ) ) : ?>
        <div class="ara-stat">
            <span class="ara-stat-number"><?php echo intval( $auto_stats['total_patterns'] ?? 0 ); ?></span>
            <span class="ara-stat-label"><?php esc_html_e( 'Pattern Groups', 'ada-repair' ); ?></span>
        </div>
        <div class="ara-stat">
            <span class="ara-stat-number" style="color:var(--ara-danger);"><?php echo intval( $auto_stats['global_candidates'] ?? 0 ); ?></span>
            <span class="ara-stat-label"><?php esc_html_e( 'Global Candidates', 'ada-repair' ); ?></span>
        </div>
        <div class="ara-stat">
            <span class="ara-stat-number" style="color:var(--ara-primary);"><?php echo intval( $auto_stats['theme_scope'] ?? 0 ); ?></span>
            <span class="ara-stat-label"><?php esc_html_e( 'Theme Scope', 'ada-repair' ); ?></span>
        </div>
        <div class="ara-stat">
            <span class="ara-stat-number"><?php echo intval( $auto_stats['component_scope'] ?? 0 ); ?></span>
            <span class="ara-stat-label"><?php esc_html_e( 'Component Scope', 'ada-repair' ); ?></span>
        </div>
        <?php endif; ?>
    </div>
    <?php endif; ?>
</div>

<?php if ( empty( $patterns ) ) : ?>
<div class="ara-card" style="margin-top:16px;">
    <p><?php esc_html_e( 'No pattern groups found. This run may not have automation data. Try importing an automation_report.json from the desktop app.', 'ada-repair' ); ?></p>
    <a href="<?php echo esc_url( admin_url( 'admin.php?page=ara-findings&run=' . $run_id ) ); ?>" class="ara-btn ara-btn--outline">
        <?php esc_html_e( 'View Raw Findings →', 'ada-repair' ); ?>
    </a>
</div>
<?php return; endif; ?>

<!-- ── Bulk Actions ──────────────────────────────────────────── -->
<div class="ara-card" style="margin-top:16px;">
    <div class="ara-bulk-actions">
        <button type="button" class="ara-btn ara-btn--sm ara-btn--success ara-bulk-approve" data-run="<?php echo esc_attr( $run_id ); ?>">
            <span class="dashicons dashicons-yes"></span>
            <?php esc_html_e( 'Approve All', 'ada-repair' ); ?>
        </button>
        <button type="button" class="ara-btn ara-btn--sm ara-btn--outline ara-bulk-skip" data-run="<?php echo esc_attr( $run_id ); ?>">
            <span class="dashicons dashicons-minus"></span>
            <?php esc_html_e( 'Skip All', 'ada-repair' ); ?>
        </button>
        <span class="ara-text-muted" style="margin-left:12px;" id="ara-decision-summary">
            <?php
            $approved = count( array_filter( $decisions, function( $d ) { return 'approve' === ( $d['action'] ?? '' ); } ) );
            $skipped  = count( array_filter( $decisions, function( $d ) { return 'skip' === ( $d['action'] ?? '' ); } ) );
            printf(
                esc_html__( '%d approved, %d skipped, %d pending', 'ada-repair' ),
                $approved, $skipped, count( $patterns ) - $approved - $skipped
            );
            ?>
        </span>
    </div>
</div>

<!-- ── Pattern Group Cards ───────────────────────────────────── -->
<?php foreach ( $patterns as $idx => $group ) :
    $pid = $use_automation
        ? ( $group['pattern_id'] ?? 'pattern-' . ( $idx + 1 ) )
        : ( $group['pattern_id'] ?? 'PAT-' . str_pad( $idx + 1, 3, '0', STR_PAD_LEFT ) );

    $scope_rec = isset( $scope_lookup[ $pid ] ) ? $scope_lookup[ $pid ] : null;
    $hint      = isset( $hint_lookup[ $pid ] ) ? $hint_lookup[ $pid ] : null;
    $decision  = isset( $decisions[ $pid ] ) ? $decisions[ $pid ] : null;

    $rule         = $group['rule_triggered'] ?? ( $group['rule_id'] ?? 'unknown' );
    $occurrences  = $group['total_occurrences'] ?? ( $group['occurrence_count'] ?? 0 );
    $pages        = $group['pages_affected'] ?? 0;
    $severity     = $group['severity_highest'] ?? ( $group['clustered_severity'] ?? 'info' );
    $region       = $group['component_region'] ?? '';
    $is_global    = ! empty( $group['global_candidate'] );
    $confidence   = $scope_rec['confidence_score'] ?? ( $group['confidence_score'] ?? 0.5 );
    $scope_label  = $scope_rec['recommended_scope'] ?? ( $group['recommended_scope'] ?? 'instance' );
    $reasoning    = $scope_rec['reasoning'] ?? '';
    $wcag         = $group['wcag_criterion'] ?? '';
    $selector     = $group['selector_pattern'] ?? ( $group['representative_selector'] ?? '' );
    $classes      = $group['shared_classes'] ?? array();
    $strategy     = $hint['repair_strategy'] ?? '';
    $file_targets = $hint['suggested_file_targets'] ?? array();
    $hint_text    = $group['fix_strategy_hint'] ?? '';

    $decision_action = $decision['action'] ?? '';
    $card_class = '';
    if ( 'approve' === $decision_action ) $card_class = 'ara-pattern-card--approved';
    elseif ( 'skip' === $decision_action ) $card_class = 'ara-pattern-card--skipped';
?>
<div class="ara-card ara-pattern-card <?php echo esc_attr( $card_class ); ?>" style="margin-top:16px;" data-pattern-id="<?php echo esc_attr( $pid ); ?>">
    <div class="ara-pattern-header">
        <div class="ara-pattern-title">
            <strong><?php echo esc_html( $pid ); ?></strong>
            <span class="ara-severity ara-severity--<?php echo esc_attr( $severity ); ?>"><?php echo esc_html( ucfirst( $severity ) ); ?></span>
            <?php if ( $wcag ) : ?>
            <span class="ara-criterion-badge"><?php echo esc_html( $wcag ); ?></span>
            <?php endif; ?>
            <?php if ( $is_global ) : ?>
            <span class="ara-badge ara-badge--global-candidate"><?php esc_html_e( 'Global Candidate', 'ada-repair' ); ?></span>
            <?php endif; ?>
            <?php if ( $region ) : ?>
            <span class="ara-badge ara-badge--region"><?php echo esc_html( ucfirst( $region ) ); ?></span>
            <?php endif; ?>
        </div>
        <div class="ara-pattern-actions">
            <button type="button" class="ara-btn ara-btn--sm ara-btn--success ara-pattern-approve" data-run="<?php echo esc_attr( $run_id ); ?>" data-pattern="<?php echo esc_attr( $pid ); ?>" <?php echo 'approve' === $decision_action ? 'disabled' : ''; ?>>
                <span class="dashicons dashicons-yes"></span> <?php esc_html_e( 'Approve', 'ada-repair' ); ?>
            </button>
            <button type="button" class="ara-btn ara-btn--sm ara-btn--outline ara-pattern-skip" data-run="<?php echo esc_attr( $run_id ); ?>" data-pattern="<?php echo esc_attr( $pid ); ?>" <?php echo 'skip' === $decision_action ? 'disabled' : ''; ?>>
                <span class="dashicons dashicons-minus"></span> <?php esc_html_e( 'Skip', 'ada-repair' ); ?>
            </button>
            <select class="ara-scope-override" data-run="<?php echo esc_attr( $run_id ); ?>" data-pattern="<?php echo esc_attr( $pid ); ?>">
                <option value="" <?php selected( '', $decision['override_scope'] ?? '' ); ?>><?php esc_html_e( 'Use Recommended', 'ada-repair' ); ?></option>
                <option value="theme" <?php selected( 'theme', $decision['override_scope'] ?? '' ); ?>><?php esc_html_e( 'Theme', 'ada-repair' ); ?></option>
                <option value="component" <?php selected( 'component', $decision['override_scope'] ?? '' ); ?>><?php esc_html_e( 'Component', 'ada-repair' ); ?></option>
                <option value="instance" <?php selected( 'instance', $decision['override_scope'] ?? '' ); ?>><?php esc_html_e( 'Instance', 'ada-repair' ); ?></option>
                <option value="plugin" <?php selected( 'plugin', $decision['override_scope'] ?? '' ); ?>><?php esc_html_e( 'Plugin', 'ada-repair' ); ?></option>
            </select>
        </div>
    </div>

    <div class="ara-pattern-body">
        <p class="ara-pattern-rule">
            <strong><?php esc_html_e( 'Rule:', 'ada-repair' ); ?></strong> <?php echo esc_html( $rule ); ?>
        </p>

        <div class="ara-pattern-stats">
            <div class="ara-mini-stat">
                <span class="ara-mini-stat-num"><?php echo intval( $occurrences ); ?></span>
                <span class="ara-mini-stat-label"><?php esc_html_e( 'Occurrences', 'ada-repair' ); ?></span>
            </div>
            <div class="ara-mini-stat">
                <span class="ara-mini-stat-num"><?php echo intval( $pages ); ?></span>
                <span class="ara-mini-stat-label"><?php esc_html_e( 'Pages', 'ada-repair' ); ?></span>
            </div>
            <div class="ara-mini-stat">
                <span class="ara-mini-stat-num"><?php echo esc_html( round( $confidence * 100 ) . '%' ); ?></span>
                <span class="ara-mini-stat-label"><?php esc_html_e( 'Confidence', 'ada-repair' ); ?></span>
            </div>
            <div class="ara-mini-stat">
                <span class="ara-scope-badge ara-scope-badge--<?php echo esc_attr( $scope_label ); ?>"><?php echo esc_html( ucfirst( $scope_label ) ); ?></span>
                <span class="ara-mini-stat-label"><?php esc_html_e( 'Scope', 'ada-repair' ); ?></span>
            </div>
        </div>

        <?php if ( $reasoning ) : ?>
        <p class="ara-text-muted ara-reasoning">
            <span class="dashicons dashicons-info-outline"></span>
            <?php echo esc_html( $reasoning ); ?>
        </p>
        <?php endif; ?>

        <?php if ( ! empty( $classes ) ) : ?>
        <div class="ara-shared-classes">
            <strong><?php esc_html_e( 'Shared Classes:', 'ada-repair' ); ?></strong>
            <?php foreach ( $classes as $cls ) : ?>
                <code class="ara-class-tag"><?php echo esc_html( $cls ); ?></code>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <?php if ( $selector ) : ?>
        <div class="ara-selector-info">
            <strong><?php esc_html_e( 'Selector Pattern:', 'ada-repair' ); ?></strong>
            <code class="ara-selector"><?php echo esc_html( $selector ); ?></code>
        </div>
        <?php endif; ?>

        <details class="ara-pattern-details">
            <summary><?php esc_html_e( 'Repair Strategy & Details', 'ada-repair' ); ?></summary>
            <div class="ara-details-content">
                <?php if ( $strategy ) : ?>
                <p>
                    <strong><?php esc_html_e( 'Strategy:', 'ada-repair' ); ?></strong>
                    <span class="ara-badge ara-badge--strategy"><?php echo esc_html( str_replace( '_', ' ', $strategy ) ); ?></span>
                </p>
                <?php endif; ?>

                <?php if ( ! empty( $file_targets ) ) : ?>
                <p>
                    <strong><?php esc_html_e( 'Target Files:', 'ada-repair' ); ?></strong>
                    <?php foreach ( $file_targets as $ft ) : ?>
                        <code class="ara-file-target"><?php echo esc_html( $ft ); ?></code>
                    <?php endforeach; ?>
                </p>
                <?php endif; ?>

                <?php if ( $hint_text ) : ?>
                <p class="ara-text-muted"><?php echo esc_html( $hint_text ); ?></p>
                <?php endif; ?>
            </div>
        </details>
    </div>
</div>
<?php endforeach; ?>

<!-- ── Proceed to Step 3 ─────────────────────────────────────── -->
<div class="ara-card" style="margin-top:24px;">
    <div class="ara-wizard-actions">
        <a href="<?php echo esc_url( admin_url( 'admin.php?page=ara-dashboard&tab=import' ) ); ?>" class="ara-btn ara-btn--outline">
            <span class="dashicons dashicons-arrow-left-alt"></span>
            <?php esc_html_e( 'Back to Import', 'ada-repair' ); ?>
        </a>
        <button type="button" class="ara-btn ara-btn--primary ara-btn--lg ara-generate-plan" data-run="<?php echo esc_attr( $run_id ); ?>" <?php echo ! ARA_Security::has_api_key() ? 'disabled title="' . esc_attr__( 'API key required', 'ada-repair' ) . '"' : ''; ?>>
            <span class="dashicons dashicons-lightbulb"></span>
            <?php esc_html_e( 'Generate Fix Plan →', 'ada-repair' ); ?>
        </button>
    </div>
    <div id="ara-plan-status" class="ara-status-box" style="display:none;"></div>
</div>
