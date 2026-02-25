<?php
/**
 * Tab: Preview & Apply — Step 4 of the wizard.
 * Organized file preview: style-overrides.css, aria-enhancements.js, template-overrides.php.
 * Confirmation with rollback assurance, diff-style preview.
 * v3.1 — Unified branding & child-theme safe-write.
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
            array( 'key' => '_ara_status', 'value' => 'planned' ),
        ),
    ) );

    if ( empty( $runs ) ) {
        echo '<div class="ara-card"><p>' . esc_html__( 'No runs are ready for preview. Generate a fix plan in Step 3 first.', 'ada-repair' ) . '</p></div>';
        return;
    }

    echo '<div class="ara-card"><h2>' . esc_html__( 'Select a Run to Preview', 'ada-repair' ) . '</h2>';
    echo '<div class="ara-run-grid">';
    foreach ( $runs as $run ) {
        $label    = get_post_meta( $run->ID, '_ara_run_id', true );
        $has_auto = get_post_meta( $run->ID, '_ara_has_automation_data', true );
        printf(
            '<a href="%s" class="ara-run-card"><strong>%s</strong>%s</a>',
            esc_url( admin_url( 'admin.php?page=ara-dashboard&tab=preview&run=' . $run->ID ) ),
            esc_html( $label ),
            $has_auto ? '<span class="ara-badge ara-badge--automation">Automation</span>' : ''
        );
    }
    echo '</div></div>';
    return;
}

$plan      = get_post_meta( $run_id, '_ara_fix_plan', true );
$status    = get_post_meta( $run_id, '_ara_status', true );
$run_label = get_post_meta( $run_id, '_ara_run_id', true );
$has_auto  = get_post_meta( $run_id, '_ara_has_automation_data', true );

if ( empty( $plan ) ) {
    echo '<div class="ara-alert ara-alert--warning"><span class="dashicons dashicons-warning"></span> ';
    echo esc_html__( 'No fix plan found for this run. Go to Step 3 to generate one.', 'ada-repair' );
    echo '</div>';
    return;
}

// Check if plan has accepted fixes before calling the engine.
if ( empty( $plan['accepted'] ) ) {
    echo '<div class="ara-card ara-card--branded"><div class="ara-card-header">';
    echo '<h2><span class="dashicons dashicons-hammer" style="color:var(--ara-primary);"></span> ';
    echo esc_html__( 'Step 4: Preview & Apply Fixes', 'ada-repair' ) . ' &mdash; ' . esc_html( $run_label ) . '</h2></div></div>';
    echo '<div class="ara-alert ara-alert--warning" style="margin-top:16px;">';
    echo '<span class="dashicons dashicons-info"></span> <div>';
    echo '<strong>' . esc_html__( 'No accepted fixes to apply.', 'ada-repair' ) . '</strong><br>';
    if ( ! empty( $plan['deferred_count'] ) && $plan['deferred_count'] > 0 ) {
        echo sprintf(
            /* translators: 1: deferred count, 2: threshold percentage */
            esc_html__( '%1$d fixes were deferred because their confidence is below the %2$s threshold. You can lower the threshold in Settings or review deferred fixes in Step 3.', 'ada-repair' ),
            intval( $plan['deferred_count'] ),
            number_format( (float) ( $plan['threshold_used'] ?? 0.70 ) * 100 ) . '%'
        );
    } else {
        echo esc_html__( 'The plan did not generate any applicable fixes. Check that patterns were approved in Step 2 and an API key is configured in Settings.', 'ada-repair' );
    }
    echo '</div></div>';
    echo '<div class="ara-card" style="margin-top:16px;"><div class="ara-wizard-actions">';
    echo '<a href="' . esc_url( admin_url( 'admin.php?page=ara-dashboard&tab=plan&run=' . $run_id ) ) . '" class="ara-btn ara-btn--outline">';
    echo '<span class="dashicons dashicons-arrow-left-alt"></span> ' . esc_html__( 'Back to Fix Plan', 'ada-repair' ) . '</a>';
    echo '<a href="' . esc_url( admin_url( 'admin.php?page=ara-settings' ) ) . '" class="ara-btn ara-btn--outline">';
    echo '<span class="dashicons dashicons-admin-generic"></span> ' . esc_html__( 'Adjust Settings', 'ada-repair' ) . '</a>';
    echo '</div></div>';
    return;
}

// Build preview diffs.
$engine    = new ARA_Patch_Engine( $run_id );
$diffs     = $engine->preview();
$has_error = is_wp_error( $diffs );

// Organize diffs by file type for the v3.1 organized file display.
$file_groups = array(
    'style-overrides'    => array( 'label' => __( 'Style Overrides', 'ada-repair' ), 'icon' => 'dashicons-art', 'color' => 'var(--ara-primary)', 'files' => array() ),
    'aria-enhancements'  => array( 'label' => __( 'ARIA Enhancements', 'ada-repair' ), 'icon' => 'dashicons-editor-code', 'color' => 'var(--ara-warning)', 'files' => array() ),
    'template-overrides' => array( 'label' => __( 'Template Overrides', 'ada-repair' ), 'icon' => 'dashicons-wordpress', 'color' => '#9333ea', 'files' => array() ),
    'other'              => array( 'label' => __( 'Other Files', 'ada-repair' ), 'icon' => 'dashicons-media-code', 'color' => 'var(--ara-text-muted)', 'files' => array() ),
);

if ( ! $has_error && ! empty( $diffs ) ) {
    foreach ( $diffs as $diff ) {
        $file = $diff['file'];
        if ( false !== strpos( $file, 'style-overrides' ) || preg_match( '/\.css$/i', $file ) ) {
            $file_groups['style-overrides']['files'][] = $diff;
        } elseif ( false !== strpos( $file, 'aria-enhancements' ) || preg_match( '/\.js$/i', $file ) ) {
            $file_groups['aria-enhancements']['files'][] = $diff;
        } elseif ( false !== strpos( $file, 'template-overrides' ) || preg_match( '/\.php$/i', $file ) ) {
            $file_groups['template-overrides']['files'][] = $diff;
        } else {
            $file_groups['other']['files'][] = $diff;
        }
    }
}
?>

<!-- ── Step 4 Header ─────────────────────────────────────────── -->
<div class="ara-card ara-card--branded">
    <div class="ara-card-header">
        <h2>
            <span class="dashicons dashicons-hammer" style="color:var(--ara-primary);"></span>
            <?php esc_html_e( 'Step 4: Preview & Apply Fixes', 'ada-repair' ); ?>
            &mdash; <?php echo esc_html( $run_label ); ?>
        </h2>
        <p class="ara-text-muted">
            <?php esc_html_e( 'Review the exact changes that will be written to your child theme. All files are organized under /child-theme/ada-repair/.', 'ada-repair' ); ?>
        </p>
    </div>

    <?php if ( ! $has_error && ! empty( $diffs ) ) : ?>
    <div class="ara-stats-row">
        <div class="ara-stat">
            <span class="ara-stat-number"><?php echo count( $diffs ); ?></span>
            <span class="ara-stat-label"><?php esc_html_e( 'Files', 'ada-repair' ); ?></span>
        </div>
        <div class="ara-stat">
            <span class="ara-stat-number" style="color:var(--ara-success);"><?php echo intval( $plan['accepted_count'] ); ?></span>
            <span class="ara-stat-label"><?php esc_html_e( 'Fixes', 'ada-repair' ); ?></span>
        </div>
        <div class="ara-stat">
            <span class="ara-stat-number"><?php echo count( array_filter( $file_groups, function( $g ) { return ! empty( $g['files'] ); } ) ); ?></span>
            <span class="ara-stat-label"><?php esc_html_e( 'File Categories', 'ada-repair' ); ?></span>
        </div>
    </div>
    <?php endif; ?>
</div>

<?php if ( $has_error ) : ?>
    <div class="ara-alert ara-alert--danger" style="margin-top:16px;">
        <span class="dashicons dashicons-warning"></span>
        <?php echo esc_html( $diffs->get_error_message() ); ?>
    </div>
<?php elseif ( empty( $diffs ) ) : ?>
    <div class="ara-card" style="margin-top:16px;">
        <p><?php esc_html_e( 'No file changes to preview. The plan may not have generated any applicable fixes.', 'ada-repair' ); ?></p>
    </div>
<?php else : ?>

    <!-- ── File Change Groups ────────────────────────────────── -->
    <?php foreach ( $file_groups as $group_key => $group ) :
        if ( empty( $group['files'] ) ) continue;
    ?>
    <div class="ara-card ara-file-group" style="margin-top:16px;border-left:4px solid <?php echo esc_attr( $group['color'] ); ?>;">
        <h3>
            <span class="dashicons <?php echo esc_attr( $group['icon'] ); ?>" style="color:<?php echo esc_attr( $group['color'] ); ?>;"></span>
            <?php echo esc_html( $group['label'] ); ?>
            <span class="ara-count">(<?php echo count( $group['files'] ); ?> file<?php echo count( $group['files'] ) > 1 ? 's' : ''; ?>)</span>
        </h3>

        <?php foreach ( $group['files'] as $diff ) : ?>
        <div class="ara-diff-block">
            <div class="ara-diff-header">
                <span class="dashicons dashicons-media-code"></span>
                <strong><?php echo esc_html( $diff['file'] ); ?></strong>
                <span class="ara-count">(<?php echo intval( $diff['changes'] ); ?> <?php esc_html_e( 'fixes', 'ada-repair' ); ?>)</span>
                <?php if ( empty( $diff['old'] ) ) : ?>
                <span class="ara-badge ara-badge--new-file"><?php esc_html_e( 'New File', 'ada-repair' ); ?></span>
                <?php else : ?>
                <span class="ara-badge ara-badge--modified"><?php esc_html_e( 'Modified', 'ada-repair' ); ?></span>
                <?php endif; ?>
            </div>

            <?php if ( ! empty( $diff['old'] ) ) : ?>
            <details class="ara-code-details">
                <summary>
                    <span class="ara-diff-label ara-diff-label--old"><?php esc_html_e( 'Current Content', 'ada-repair' ); ?></span>
                </summary>
                <pre class="ara-code-preview ara-code--old"><code><?php echo esc_html( $diff['old'] ); ?></code></pre>
            </details>
            <?php else : ?>
            <p class="ara-text-muted" style="margin:4px 0 8px;">
                <span class="dashicons dashicons-plus-alt" style="color:var(--ara-success);"></span>
                <em><?php esc_html_e( 'File will be created.', 'ada-repair' ); ?></em>
            </p>
            <?php endif; ?>

            <details open class="ara-code-details">
                <summary>
                    <span class="ara-diff-label ara-diff-label--new"><?php esc_html_e( 'New Content', 'ada-repair' ); ?></span>
                </summary>
                <pre class="ara-code-preview ara-code--new"><code><?php echo esc_html( $diff['new'] ); ?></code></pre>
            </details>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endforeach; ?>

    <!-- ── Confirmation Panel ────────────────────────────────── -->
    <?php if ( 'planned' === $status ) : ?>
    <div class="ara-card ara-confirm-panel" style="margin-top:24px;">
        <h3>
            <span class="dashicons dashicons-shield" style="color:var(--ara-success);"></span>
            <?php esc_html_e( 'Ready to Apply', 'ada-repair' ); ?>
        </h3>

        <div class="ara-safety-checklist">
            <div class="ara-safety-item">
                <span class="dashicons dashicons-yes-alt" style="color:var(--ara-success);"></span>
                <?php esc_html_e( 'Automatic rollback snapshot will be created before any changes.', 'ada-repair' ); ?>
            </div>
            <div class="ara-safety-item">
                <span class="dashicons dashicons-yes-alt" style="color:var(--ara-success);"></span>
                <?php esc_html_e( 'All changes are written to child theme only — parent theme is never modified.', 'ada-repair' ); ?>
            </div>
            <div class="ara-safety-item">
                <span class="dashicons dashicons-yes-alt" style="color:var(--ara-success);"></span>
                <?php esc_html_e( 'Files are organized in /ada-repair/ directory for easy management.', 'ada-repair' ); ?>
            </div>
        </div>

        <label class="ara-confirm-label">
            <input type="checkbox" id="ara-confirm-checkbox" class="ara-confirm-checkbox">
            <?php esc_html_e( 'I have reviewed the changes above and want to apply them to my child theme.', 'ada-repair' ); ?>
        </label>

        <button type="button" class="ara-btn ara-btn--primary ara-btn--lg ara-apply-btn" data-run="<?php echo esc_attr( $run_id ); ?>" disabled>
            <span class="dashicons dashicons-hammer"></span>
            <?php esc_html_e( 'Apply Fixes to Child Theme', 'ada-repair' ); ?>
        </button>
    </div>
    <?php elseif ( 'applied' === $status ) : ?>
    <div class="ara-alert ara-alert--success" style="margin-top:16px;">
        <span class="dashicons dashicons-yes-alt"></span>
        <strong><?php esc_html_e( 'These fixes have been applied.', 'ada-repair' ); ?></strong>
        <a href="<?php echo esc_url( admin_url( 'admin.php?page=ara-history&run=' . $run_id ) ); ?>" class="ara-btn ara-btn--sm ara-btn--outline" style="margin-left:12px;">
            <?php esc_html_e( 'View in History →', 'ada-repair' ); ?>
        </a>
    </div>
    <?php endif; ?>

<?php endif; ?>

<!-- ── Wizard Navigation ─────────────────────────────────────── -->
<div class="ara-card" style="margin-top:24px;">
    <div class="ara-wizard-actions">
        <a href="<?php echo esc_url( admin_url( 'admin.php?page=ara-dashboard&tab=plan&run=' . $run_id ) ); ?>" class="ara-btn ara-btn--outline">
            <span class="dashicons dashicons-arrow-left-alt"></span>
            <?php esc_html_e( 'Back to Fix Plan', 'ada-repair' ); ?>
        </a>
    </div>
</div>

<div id="ara-apply-status" class="ara-status-box" style="display:none;"></div>
