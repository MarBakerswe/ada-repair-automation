<?php
/**
 * Tab: Settings — API key, model, confidence threshold, safe mode, apply mode.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$api_key    = ARA_Security::get_api_key();
$has_key    = ! empty( $api_key );
$model      = get_option( 'ara_ai_model', 'gpt-4o' );
$endpoint   = get_option( 'ara_api_endpoint', 'https://api.openai.com/v1/chat/completions' );
$safe_mode  = get_option( 'ara_safe_mode', '1' );
$threshold  = get_option( 'ara_confidence_threshold', 0.70 );
$apply_mode = get_option( 'ara_apply_mode', 'preview' );

$masked_key = '';
if ( $has_key ) {
    $masked_key = substr( $api_key, 0, 4 ) . str_repeat( '•', max( 0, strlen( $api_key ) - 8 ) ) . substr( $api_key, -4 );
}
?>

<form method="post" action="">
    <?php wp_nonce_field( 'ara_settings' ); ?>
    <input type="hidden" name="ara_save_settings" value="1">

    <div class="ara-card">
        <h2><?php esc_html_e( 'AI Configuration', 'ada-repair' ); ?></h2>

        <table class="form-table">
            <tr>
                <th scope="row">
                    <label for="ara_api_key"><?php esc_html_e( 'API Key', 'ada-repair' ); ?></label>
                </th>
                <td>
                    <input type="password" name="ara_api_key" id="ara_api_key" class="regular-text"
                           placeholder="<?php echo $has_key ? esc_attr( $masked_key ) : esc_attr__( 'sk-...', 'ada-repair' ); ?>"
                           autocomplete="off">
                    <p class="description">
                        <?php if ( $has_key ) : ?>
                            <span class="ara-key-status ara-key-status--ok">✓ <?php esc_html_e( 'Key is configured', 'ada-repair' ); ?></span>
                            <?php esc_html_e( '— enter a new key to replace it, or leave blank to keep the current key.', 'ada-repair' ); ?>
                        <?php else : ?>
                            <span class="ara-key-status ara-key-status--missing">✗ <?php esc_html_e( 'No key configured', 'ada-repair' ); ?></span>
                            <?php esc_html_e( '— required for fix generation. Stored encrypted.', 'ada-repair' ); ?>
                        <?php endif; ?>
                    </p>
                    <button type="button" class="button button-small" id="ara-test-key" <?php echo $has_key ? '' : 'disabled'; ?>>
                        <?php esc_html_e( 'Test Connection', 'ada-repair' ); ?>
                    </button>
                    <span id="ara-test-result"></span>
                </td>
            </tr>

            <tr>
                <th scope="row">
                    <label for="ara_api_endpoint"><?php esc_html_e( 'API Endpoint', 'ada-repair' ); ?></label>
                </th>
                <td>
                    <input type="url" name="ara_api_endpoint" id="ara_api_endpoint" class="regular-text"
                           value="<?php echo esc_attr( $endpoint ); ?>">
                    <p class="description"><?php esc_html_e( 'OpenAI-compatible chat completions endpoint.', 'ada-repair' ); ?></p>
                </td>
            </tr>

            <tr>
                <th scope="row">
                    <label for="ara_ai_model"><?php esc_html_e( 'Model', 'ada-repair' ); ?></label>
                </th>
                <td>
                    <select name="ara_ai_model" id="ara_ai_model">
                        <option value="gpt-4o" <?php selected( $model, 'gpt-4o' ); ?>>GPT-4o</option>
                        <option value="gpt-4o-mini" <?php selected( $model, 'gpt-4o-mini' ); ?>>GPT-4o Mini</option>
                        <option value="gpt-4-turbo" <?php selected( $model, 'gpt-4-turbo' ); ?>>GPT-4 Turbo</option>
                        <option value="gpt-3.5-turbo" <?php selected( $model, 'gpt-3.5-turbo' ); ?>>GPT-3.5 Turbo</option>
                        <option value="claude-sonnet-4-20250514" <?php selected( $model, 'claude-sonnet-4-20250514' ); ?>>Claude Sonnet 4</option>
                        <option value="claude-3-5-sonnet-20241022" <?php selected( $model, 'claude-3-5-sonnet-20241022' ); ?>>Claude 3.5 Sonnet</option>
                    </select>
                    <p class="description"><?php esc_html_e( 'Select the model for generating accessibility fixes.', 'ada-repair' ); ?></p>
                </td>
            </tr>
        </table>
    </div>

    <div class="ara-card" style="margin-top:24px;">
        <h2><?php esc_html_e( 'Fix Behavior', 'ada-repair' ); ?></h2>

        <table class="form-table">
            <tr>
                <th scope="row">
                    <label for="ara_confidence_threshold"><?php esc_html_e( 'Confidence Threshold', 'ada-repair' ); ?></label>
                </th>
                <td>
                    <input type="range" name="ara_confidence_threshold" id="ara_confidence_threshold"
                           min="0.5" max="1.0" step="0.05"
                           value="<?php echo esc_attr( $threshold ); ?>">
                    <span id="ara-threshold-display"><?php echo esc_html( round( $threshold * 100 ) . '%' ); ?></span>
                    <p class="description"><?php esc_html_e( 'Fixes below this confidence level will be deferred. Default: 85%.', 'ada-repair' ); ?></p>
                </td>
            </tr>

            <tr>
                <th scope="row"><?php esc_html_e( 'Safe Mode', 'ada-repair' ); ?></th>
                <td>
                    <label>
                        <input type="checkbox" name="ara_safe_mode" value="1" <?php checked( $safe_mode, '1' ); ?>>
                        <?php esc_html_e( 'Enable Safe Mode — only apply low-risk fixes automatically, require manual review for medium/high.', 'ada-repair' ); ?>
                    </label>
                </td>
            </tr>

            <tr>
                <th scope="row">
                    <label for="ara_apply_mode"><?php esc_html_e( 'Apply Mode', 'ada-repair' ); ?></label>
                </th>
                <td>
                    <select name="ara_apply_mode" id="ara_apply_mode">
                        <option value="preview" <?php selected( $apply_mode, 'preview' ); ?>><?php esc_html_e( 'Preview first (recommended)', 'ada-repair' ); ?></option>
                        <option value="auto" <?php selected( $apply_mode, 'auto' ); ?>><?php esc_html_e( 'Auto-apply after generation', 'ada-repair' ); ?></option>
                    </select>
                    <p class="description"><?php esc_html_e( 'Preview mode shows diffs before writing. Auto mode applies immediately (rollback always available).', 'ada-repair' ); ?></p>
                </td>
            </tr>
        </table>
    </div>

    <p class="submit">
        <button type="submit" class="button button-primary"><?php esc_html_e( 'Save Settings', 'ada-repair' ); ?></button>
    </p>
</form>

<div class="ara-card" style="margin-top:24px;">
    <h2><?php esc_html_e( 'System Information', 'ada-repair' ); ?></h2>
    <table class="widefat striped">
        <tbody>
            <tr>
                <td><strong><?php esc_html_e( 'Plugin Version', 'ada-repair' ); ?></strong></td>
                <td><?php echo esc_html( ARA_VERSION ); ?></td>
            </tr>
            <tr>
                <td><strong><?php esc_html_e( 'Active Theme', 'ada-repair' ); ?></strong></td>
                <td><?php echo esc_html( wp_get_theme()->get( 'Name' ) ); ?></td>
            </tr>
            <tr>
                <td><strong><?php esc_html_e( 'Is Child Theme?', 'ada-repair' ); ?></strong></td>
                <td>
                    <?php if ( wp_get_theme()->parent() ) : ?>
                        <span style="color:#46b450;">✓ <?php esc_html_e( 'Yes', 'ada-repair' ); ?></span>
                        (<?php esc_html_e( 'Parent:', 'ada-repair' ); ?> <?php echo esc_html( wp_get_theme()->parent()->get( 'Name' ) ); ?>)
                    <?php else : ?>
                        <span style="color:#dc3232;">✗ <?php esc_html_e( 'No — a child theme is required for ADA Repair to work.', 'ada-repair' ); ?></span>
                        <button type="button" class="button button-small" id="ara-settings-scaffold" style="margin-left:8px;">
                            <span class="dashicons dashicons-admin-appearance" style="margin-top:3px;font-size:16px;"></span>
                            <?php esc_html_e( 'Generate Child Theme', 'ada-repair' ); ?>
                        </button>
                        <span id="ara-scaffold-result"></span>
                    <?php endif; ?>
                </td>
            </tr>
            <tr>
                <td><strong><?php esc_html_e( 'ZipArchive', 'ada-repair' ); ?></strong></td>
                <td>
                    <?php echo class_exists( 'ZipArchive' ) ? '<span style="color:#46b450;">✓ Available</span>' : '<span style="color:#dc3232;">✗ Not available — rollback disabled</span>'; ?>
                </td>
            </tr>
            <tr>
                <td><strong><?php esc_html_e( 'OpenSSL', 'ada-repair' ); ?></strong></td>
                <td>
                    <?php echo function_exists( 'openssl_encrypt' ) ? '<span style="color:#46b450;">✓ Available (API key encrypted)</span>' : '<span style="color:#ffb300;">⚠ Not available (API key stored base64 only)</span>'; ?>
                </td>
            </tr>
        </tbody>
    </table>
</div>

<div class="ara-card" style="margin-top:24px;">
    <h2><span class="dashicons dashicons-admin-tools" style="margin-right:4px;"></span> <?php esc_html_e( 'File Permission Diagnostics', 'ada-repair' ); ?></h2>
    <p class="description"><?php esc_html_e( 'Verify that ADA Repair can write files to the child theme directory. This creates and deletes a temporary test file.', 'ada-repair' ); ?></p>
    <p>
        <button type="button" class="button" id="ara-settings-test-write">
            <span class="dashicons dashicons-yes-alt" style="margin-top:3px;font-size:16px;"></span>
            <?php esc_html_e( 'Test Write Access', 'ada-repair' ); ?>
        </button>
        <span id="ara-settings-write-result"></span>
    </p>
</div>
