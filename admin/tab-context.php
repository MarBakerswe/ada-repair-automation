<?php
/**
 * Tab: Site Context — Full WordPress ecosystem analysis.
 *
 * @since 2.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$analyzer = new ARA_Context_Analyzer();
$cached   = get_transient( 'ara_context_map' );
?>

<div class="ara-card">
    <div class="ara-card-header" style="display:flex;justify-content:space-between;align-items:center;">
        <h2 style="margin:0;"><?php esc_html_e( 'Site Context Analysis', 'ada-repair' ); ?></h2>
        <button type="button" class="button button-primary" id="ara-run-context">
            <span class="dashicons dashicons-search" style="margin-top:3px;"></span>
            <?php echo $cached ? esc_html__( 'Re-run Analysis', 'ada-repair' ) : esc_html__( 'Run Analysis', 'ada-repair' ); ?>
        </button>
    </div>
    <p class="description">
        <?php esc_html_e( 'Analyzes your active theme, plugins, menus, custom post types, and codebase patterns. This context is fed into the AI to generate more accurate, conflict-free fixes.', 'ada-repair' ); ?>
    </p>
    <div id="ara-context-status" class="ara-status-box" style="display:none;"></div>
</div>

<?php if ( $cached ) :
    $ctx = $cached;
    $t   = $ctx['theme'];
    $p   = $ctx['plugins'];
    $c   = $ctx['codebase'];
    $perm = $ctx['permissions'];
?>

<p class="description" style="margin:12px 0 4px;">
    <?php printf(
        /* translators: %s: date/time */
        esc_html__( 'Last analyzed: %s', 'ada-repair' ),
        esc_html( $ctx['analyzed_at'] )
    ); ?>
    &nbsp;|&nbsp; WordPress <?php echo esc_html( $ctx['wp_version'] ); ?>
    &nbsp;|&nbsp; PHP <?php echo esc_html( $ctx['php_version'] ); ?>
</p>

<!-- THEME -->
<div class="ara-card" style="margin-top:16px;">
    <h3><span class="dashicons dashicons-admin-appearance" style="margin-right:4px;"></span> <?php esc_html_e( 'Theme', 'ada-repair' ); ?></h3>
    <table class="widefat striped">
        <tbody>
            <tr>
                <td width="200"><strong><?php esc_html_e( 'Active Theme', 'ada-repair' ); ?></strong></td>
                <td><?php echo esc_html( $t['name'] . ' v' . $t['version'] ); ?></td>
            </tr>
            <tr>
                <td><strong><?php esc_html_e( 'Child Theme', 'ada-repair' ); ?></strong></td>
                <td>
                    <?php if ( $t['is_child_theme'] ) : ?>
                        <span style="color:#46b450;">✓ <?php esc_html_e( 'Yes', 'ada-repair' ); ?></span>
                        — <?php esc_html_e( 'Parent:', 'ada-repair' ); ?> <?php echo esc_html( $t['parent_name'] . ' v' . $t['parent_version'] ); ?>
                    <?php else : ?>
                        <span style="color:#dc3232;">✗ <?php esc_html_e( 'No child theme active', 'ada-repair' ); ?></span>
                        <button type="button" class="button button-small" id="ara-generate-scaffold" style="margin-left:8px;">
                            <?php esc_html_e( 'Generate Child Theme', 'ada-repair' ); ?>
                        </button>
                    <?php endif; ?>
                </td>
            </tr>
            <?php if ( ! empty( $t['child_overrides'] ) ) : ?>
            <tr>
                <td><strong><?php esc_html_e( 'Template Overrides', 'ada-repair' ); ?></strong></td>
                <td><code><?php echo esc_html( implode( ', ', $t['child_overrides'] ) ); ?></code></td>
            </tr>
            <?php endif; ?>
            <tr>
                <td><strong><?php esc_html_e( 'Template Files', 'ada-repair' ); ?></strong></td>
                <td>
                    <?php echo esc_html( count( $t['template_files'] ) ); ?>
                    <?php if ( ! empty( $t['template_files'] ) ) : ?>
                        <details style="margin-top:4px;">
                            <summary><?php esc_html_e( 'Show files', 'ada-repair' ); ?></summary>
                            <code style="display:block;margin-top:4px;font-size:11px;line-height:1.6;"><?php echo esc_html( implode( "\n", $t['template_files'] ) ); ?></code>
                        </details>
                    <?php endif; ?>
                </td>
            </tr>
            <tr>
                <td><strong><?php esc_html_e( 'Theme Supports', 'ada-repair' ); ?></strong></td>
                <td>
                    <?php foreach ( $t['theme_supports'] as $support ) : ?>
                        <span class="ara-badge" style="margin:2px 4px 2px 0;background:#e8f0fe;color:#1967d2;"><?php echo esc_html( $support ); ?></span>
                    <?php endforeach; ?>
                </td>
            </tr>
        </tbody>
    </table>
</div>

<!-- PLUGINS -->
<div class="ara-card" style="margin-top:16px;">
    <h3><span class="dashicons dashicons-admin-plugins" style="margin-right:4px;"></span> <?php esc_html_e( 'Active Plugins', 'ada-repair' ); ?>
        <span class="ara-count">(<?php echo esc_html( $p['active_count'] ); ?>)</span>
    </h3>

    <?php
    $plugin_sections = array(
        'page_builders'    => array( 'label' => __( 'Page Builders', 'ada-repair' ), 'icon' => '🏗️', 'color' => '#dc3232' ),
        'form_plugins'     => array( 'label' => __( 'Form Plugins', 'ada-repair' ), 'icon' => '📋', 'color' => '#0073aa' ),
        'slider_plugins'   => array( 'label' => __( 'Sliders / Carousels', 'ada-repair' ), 'icon' => '🎠', 'color' => '#ffb300' ),
        'menu_plugins'     => array( 'label' => __( 'Menu Enhancers', 'ada-repair' ), 'icon' => '📌', 'color' => '#826eb4' ),
        'companion_plugins'=> array( 'label' => __( 'Theme Companion', 'ada-repair' ), 'icon' => '🔗', 'color' => '#46b450' ),
    );

    foreach ( $plugin_sections as $key => $meta ) :
        if ( ! empty( $p[ $key ] ) ) : ?>
            <div class="ara-context-plugin-group" style="margin:12px 0;">
                <h4 style="margin:0 0 4px;">
                    <?php echo $meta['icon']; ?> <?php echo esc_html( $meta['label'] ); ?>
                    <span style="color:<?php echo esc_attr( $meta['color'] ); ?>;font-size:12px;font-weight:600;margin-left:4px;">(<?php echo count( $p[ $key ] ); ?>)</span>
                </h4>
                <ul style="margin:0;padding-left:20px;">
                    <?php foreach ( $p[ $key ] as $plugin ) : ?>
                        <li><strong><?php echo esc_html( $plugin['name'] ); ?></strong> <span class="ara-count">v<?php echo esc_html( $plugin['version'] ); ?></span></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif;
    endforeach; ?>

    <?php if ( ! empty( $p['other_plugins'] ) ) : ?>
        <details style="margin-top:8px;">
            <summary><?php printf( esc_html__( 'Other plugins (%d)', 'ada-repair' ), count( $p['other_plugins'] ) ); ?></summary>
            <ul style="margin:4px 0 0;padding-left:20px;">
                <?php foreach ( $p['other_plugins'] as $plugin ) : ?>
                    <li><?php echo esc_html( $plugin['name'] ); ?> <span class="ara-count">v<?php echo esc_html( $plugin['version'] ); ?></span></li>
                <?php endforeach; ?>
            </ul>
        </details>
    <?php endif; ?>
</div>

<!-- CODEBASE -->
<div class="ara-card" style="margin-top:16px;">
    <h3><span class="dashicons dashicons-editor-code" style="margin-right:4px;"></span> <?php esc_html_e( 'Codebase Awareness', 'ada-repair' ); ?></h3>
    <table class="widefat striped">
        <tbody>
            <?php if ( ! empty( $c['theme_framework'] ) ) : ?>
            <tr>
                <td width="200"><strong><?php esc_html_e( 'Theme Framework', 'ada-repair' ); ?></strong></td>
                <td><span class="ara-badge" style="background:#e8f0fe;color:#1967d2;"><?php echo esc_html( $c['theme_framework'] ); ?></span></td>
            </tr>
            <?php endif; ?>
            <tr>
                <td><strong><?php esc_html_e( 'Navigation Menus', 'ada-repair' ); ?></strong></td>
                <td>
                    <?php if ( ! empty( $c['menus'] ) ) : ?>
                        <?php foreach ( $c['menus'] as $slug => $menu ) : ?>
                            <span class="ara-badge" style="margin:2px;<?php echo $menu['assigned'] ? 'background:#e6f4ea;color:#137333;' : 'background:#fce8e6;color:#c5221f;'; ?>">
                                <?php echo esc_html( $slug ); ?>
                                <?php echo $menu['assigned'] ? '✓' : '✗'; ?>
                            </span>
                        <?php endforeach; ?>
                    <?php else : ?>
                        <em><?php esc_html_e( 'None registered', 'ada-repair' ); ?></em>
                    <?php endif; ?>
                </td>
            </tr>
            <tr>
                <td><strong><?php esc_html_e( 'Custom Post Types', 'ada-repair' ); ?></strong></td>
                <td>
                    <?php if ( ! empty( $c['custom_post_types'] ) ) : ?>
                        <?php foreach ( $c['custom_post_types'] as $cpt ) : ?>
                            <code style="margin:2px;"><?php echo esc_html( $cpt ); ?></code>
                        <?php endforeach; ?>
                    <?php else : ?>
                        <em><?php esc_html_e( 'None', 'ada-repair' ); ?></em>
                    <?php endif; ?>
                </td>
            </tr>
            <tr>
                <td><strong><?php esc_html_e( 'Widget Areas', 'ada-repair' ); ?></strong></td>
                <td>
                    <?php echo ! empty( $c['sidebars'] ) ? esc_html( implode( ', ', $c['sidebars'] ) ) : '<em>' . esc_html__( 'None', 'ada-repair' ) . '</em>'; ?>
                </td>
            </tr>
            <tr>
                <td><strong><?php esc_html_e( 'Nav Walkers', 'ada-repair' ); ?></strong></td>
                <td>
                    <?php echo ! empty( $c['nav_walkers'] ) ? '<code>' . esc_html( implode( '</code>, <code>', $c['nav_walkers'] ) ) . '</code>' : '<em>' . esc_html__( 'None detected', 'ada-repair' ) . '</em>'; ?>
                </td>
            </tr>
            <tr>
                <td><strong><?php esc_html_e( 'JS Components', 'ada-repair' ); ?></strong></td>
                <td>
                    <?php echo ! empty( $c['js_components'] ) ? esc_html( implode( ', ', $c['js_components'] ) ) : '<em>' . esc_html__( 'None detected', 'ada-repair' ) . '</em>'; ?>
                </td>
            </tr>
            <?php if ( ! empty( $c['shortcodes'] ) ) : ?>
            <tr>
                <td><strong><?php esc_html_e( 'Shortcodes', 'ada-repair' ); ?></strong></td>
                <td>
                    <details>
                        <summary><?php printf( esc_html__( '%d registered', 'ada-repair' ), count( $c['shortcodes'] ) ); ?></summary>
                        <code style="display:block;margin-top:4px;font-size:11px;line-height:1.6;"><?php echo esc_html( implode( ', ', $c['shortcodes'] ) ); ?></code>
                    </details>
                </td>
            </tr>
            <?php endif; ?>
        </tbody>
    </table>
</div>

<!-- PERMISSIONS -->
<div class="ara-card" style="margin-top:16px;">
    <h3><span class="dashicons dashicons-lock" style="margin-right:4px;"></span> <?php esc_html_e( 'File Permissions', 'ada-repair' ); ?></h3>
    <table class="widefat striped">
        <tbody>
            <tr>
                <td width="200"><strong><?php esc_html_e( 'Child Theme Exists', 'ada-repair' ); ?></strong></td>
                <td><?php echo $perm['child_theme_exists'] ? '<span style="color:#46b450;">✓</span>' : '<span style="color:#dc3232;">✗</span>'; ?></td>
            </tr>
            <tr>
                <td><strong><?php esc_html_e( 'Child Theme Writable', 'ada-repair' ); ?></strong></td>
                <td><?php echo $perm['child_theme_writable'] ? '<span style="color:#46b450;">✓</span>' : '<span style="color:#dc3232;">✗</span>'; ?></td>
            </tr>
            <tr>
                <td><strong><?php esc_html_e( 'Repair Dir Exists', 'ada-repair' ); ?></strong></td>
                <td><?php echo $perm['repair_dir_exists'] ? '<span style="color:#46b450;">✓</span>' : '<span style="color:#888;">—</span>'; ?></td>
            </tr>
            <tr>
                <td><strong><?php esc_html_e( 'Can Create Files', 'ada-repair' ); ?></strong></td>
                <td><?php echo $perm['can_create_files'] ? '<span style="color:#46b450;">✓</span>' : '<span style="color:#dc3232;">✗</span>'; ?></td>
            </tr>
        </tbody>
    </table>

    <?php if ( ! empty( $perm['details'] ) ) : ?>
        <div style="margin-top:8px;padding:8px 12px;background:#fcf0f1;border-radius:4px;">
            <?php foreach ( $perm['details'] as $detail ) : ?>
                <p style="margin:2px 0;color:#dc3232;"><span class="dashicons dashicons-warning" style="font-size:16px;"></span> <?php echo esc_html( $detail ); ?></p>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <p style="margin-top:12px;">
        <button type="button" class="button button-small" id="ara-test-write">
            <span class="dashicons dashicons-admin-tools" style="margin-top:3px;font-size:16px;"></span>
            <?php esc_html_e( 'Test Write Access', 'ada-repair' ); ?>
        </button>
        <span id="ara-write-result"></span>
    </p>
</div>

<!-- OVERFITTING RISK -->
<?php
$risk = $analyzer->assess_overfitting_risk();
?>
<div class="ara-card" style="margin-top:16px;">
    <h3><span class="dashicons dashicons-warning" style="margin-right:4px;"></span> <?php esc_html_e( 'Overfitting Risk Assessment', 'ada-repair' ); ?></h3>
    <p>
        <span class="ara-risk ara-risk--<?php echo esc_attr( $risk['level'] ); ?>">
            <?php echo esc_html( strtoupper( $risk['level'] ) ); ?>
        </span>
        <?php printf(
            esc_html__( 'Score: %s', 'ada-repair' ),
            '<strong>' . esc_html( round( $risk['score'] * 100 ) ) . '%</strong>'
        ); ?>
    </p>
    <?php if ( ! empty( $risk['reasons'] ) ) : ?>
        <ul style="margin:4px 0 0;padding-left:20px;">
            <?php foreach ( $risk['reasons'] as $reason ) : ?>
                <li><?php echo esc_html( $reason ); ?></li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</div>

<?php else : ?>
    <div class="ara-card" style="margin-top:16px;text-align:center;padding:40px;">
        <span class="dashicons dashicons-info-outline" style="font-size:48px;color:#c3c4c7;"></span>
        <p style="margin-top:12px;color:#666;">
            <?php esc_html_e( 'No analysis data yet. Click "Run Analysis" above to scan your site\'s theme, plugins, and codebase.', 'ada-repair' ); ?>
        </p>
    </div>
<?php endif; ?>
