<?php
/**
 * AI Client — OpenAI-compatible chat completions for fix generation.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class ARA_AI {

    private $api_key;
    private $model;
    private $endpoint;

    /**
     * @param string|null $api_key Override key (used by test_connection).
     */
    public function __construct( $api_key = null ) {
        $this->api_key  = $api_key ?: ARA_Security::get_api_key();
        $this->model    = get_option( 'ara_ai_model', 'gpt-4o' );
        $this->endpoint = get_option( 'ara_api_endpoint', 'https://api.openai.com/v1/chat/completions' );
    }

    /**
     * Ping the API to verify key validity.
     */
    public function test_connection() {
        $response = $this->chat( array(
            array(
                'role'    => 'user',
                'content' => 'Respond with: ok',
            ),
        ), 10 );

        if ( is_wp_error( $response ) ) {
            return $response;
        }

        return true;
    }

    /**
     * Generate fix suggestions for a batch of findings.
     *
     * @param  array $findings Array of finding arrays.
     * @param  array $context  Extra context (theme, pages, etc.).
     * @return array|WP_Error  Array of fix objects.
     */
    public function generate_fixes( $findings, $context = array() ) {
        $system_prompt = $this->build_system_prompt( $context );
        $user_prompt   = $this->build_user_prompt( $findings, $context );

        $messages = array(
            array( 'role' => 'system', 'content' => $system_prompt ),
            array( 'role' => 'user',   'content' => $user_prompt ),
        );

        $response = $this->chat( $messages, 120 );

        if ( is_wp_error( $response ) ) {
            return $response;
        }

        $content = $this->extract_content( $response );

        // Try to parse JSON from the response.
        $json = $this->extract_json( $content );
        if ( null === $json ) {
            return new WP_Error( 'ai_parse', __( 'Could not parse fix suggestions from AI response.', 'ada-repair' ) );
        }

        return $json;
    }

    /* ── Internal ─────────────────────────────────────────────── */

    /**
     * Send a chat completion request.
     */
    private function chat( $messages, $timeout = 60 ) {
        if ( empty( $this->api_key ) ) {
            return new WP_Error( 'no_key', __( 'API key is not configured.', 'ada-repair' ) );
        }

        $body = array(
            'model'       => $this->model,
            'messages'    => $messages,
            'temperature' => 0.2,
            'max_tokens'  => 4096,
        );

        $response = wp_remote_post( $this->endpoint, array(
            'timeout' => $timeout,
            'headers' => array(
                'Content-Type'  => 'application/json',
                'Authorization' => 'Bearer ' . $this->api_key,
            ),
            'body'    => wp_json_encode( $body ),
        ) );

        if ( is_wp_error( $response ) ) {
            return new WP_Error( 'api_http', $response->get_error_message() );
        }

        $code = wp_remote_retrieve_response_code( $response );
        $body = json_decode( wp_remote_retrieve_body( $response ), true );

        if ( $code < 200 || $code >= 300 ) {
            $msg = isset( $body['error']['message'] ) ? $body['error']['message'] : wp_remote_retrieve_response_message( $response );
            return new WP_Error( 'api_error', sprintf( 'API error %d: %s', $code, $msg ) );
        }

        return $body;
    }

    /**
     * Extract text content from API response body.
     */
    private function extract_content( $body ) {
        if ( isset( $body['choices'][0]['message']['content'] ) ) {
            return $body['choices'][0]['message']['content'];
        }
        return '';
    }

    /**
     * Extract JSON array/object from a potentially markdown-wrapped response.
     */
    private function extract_json( $text ) {
        // Try direct parse first.
        $decoded = json_decode( $text, true );
        if ( json_last_error() === JSON_ERROR_NONE ) {
            return $decoded;
        }

        // Try to find ```json ... ``` block.
        if ( preg_match( '/```(?:json)?\s*([\s\S]*?)```/', $text, $m ) ) {
            $decoded = json_decode( trim( $m[1] ), true );
            if ( json_last_error() === JSON_ERROR_NONE ) {
                return $decoded;
            }
        }

        // Try to find first [ ... ] or { ... }.
        if ( preg_match( '/(\[[\s\S]*\]|\{[\s\S]*\})/', $text, $m ) ) {
            $decoded = json_decode( $m[1], true );
            if ( json_last_error() === JSON_ERROR_NONE ) {
                return $decoded;
            }
        }

        return null;
    }

    /**
     * System prompt for fix generation — includes full context map, pattern awareness,
     * and remediation feedback for iterative improvement.
     *
     * v3.3: Enhanced for near-100% remediation success rate.
     */
    private function build_system_prompt( $context ) {
        $theme_name = isset( $context['theme'] ) ? $context['theme'] : wp_get_theme()->get( 'Name' );

        // Build context section from analyzer data if available.
        $context_section = '';
        if ( ! empty( $context['ai_summary'] ) ) {
            $context_section = "\n\nSITE CONTEXT (use this to avoid conflicts and generate accurate fixes):\n" . $context['ai_summary'];
        }

        // Pattern strategy section (v3.0).
        $pattern_section = '';
        if ( ! empty( $context['pattern_summary'] ) ) {
            $pattern_section = "\n\n" . $context['pattern_summary'];
        }
        if ( ! empty( $context['strategy_summary'] ) ) {
            $ss = $context['strategy_summary'];
            $pattern_section .= sprintf(
                "\n\nSTRATEGY CONTEXT: %d findings already covered by %d global fixes and %d template fixes (%.0f%% coverage). "
                . 'The remaining findings sent to you are instance-level or uncovered. '
                . 'Focus on generating instance-specific fixes. Do NOT duplicate fixes already handled globally.',
                isset( $ss['total_findings'] ) ? $ss['total_findings'] : 0,
                isset( $ss['global_fix_count'] ) ? $ss['global_fix_count'] : 0,
                isset( $ss['template_fix_count'] ) ? $ss['template_fix_count'] : 0,
                isset( $ss['coverage_percentage'] ) ? $ss['coverage_percentage'] : 0
            );
        }

        // Remediation feedback section for iterative retry loops.
        $feedback_section = '';
        if ( ! empty( $context['remediation_feedback'] ) ) {
            $fb = $context['remediation_feedback'];
            $feedback_section = "\n\n⚠ REMEDIATION RETRY — ITERATION " . ( $fb['iteration'] ?? '?' ) . " ⚠";
            $feedback_section .= "\n" . ( $fb['instruction'] ?? '' );
            if ( ! empty( $fb['regressions'] ) ) {
                $feedback_section .= "\n\nREGRESSIONS FROM PREVIOUS ATTEMPT:";
                foreach ( $fb['regressions'] as $reg ) {
                    $feedback_section .= "\n- " . ( is_string( $reg ) ? $reg : wp_json_encode( $reg ) );
                }
            }
            if ( ! empty( $fb['failure_reasons'] ) ) {
                $feedback_section .= "\n\nFAILURE DETAILS:";
                foreach ( $fb['failure_reasons'] as $reason ) {
                    $feedback_section .= "\n- " . ( is_string( $reason ) ? $reason : wp_json_encode( $reason ) );
                }
            }
            $feedback_section .= "\n\nCRITICAL: Use HIGHER specificity, test selectors carefully, and wrap JS in try/catch.";
        }

        return <<<PROMPT
You are an expert web accessibility engineer specializing in WCAG 2.2 AA remediation.
You generate precise, production-ready code fixes for accessibility violations found on WordPress sites.
Your goal is 100% remediation success — every fix must work on the first deploy.

OUTPUT FORMAT:
1. Output ONLY a JSON array of fix objects — no other text, no markdown, no explanation.
2. Every fix MUST be safe to apply to a child theme. Never modify core WordPress, parent theme, or plugin files.

FIX OBJECT SCHEMA (every field required):
{
  "finding_id": "string — the exact finding_id from the input",
  "fix_type": "css|js|php",
  "code": "string — complete, ready-to-deploy code",
  "description": "string — what this fix does",
  "confidence": 0.0-1.0,
  "risk": "low|medium|high",
  "scope": "theme|component|plugin|instance",
  "wcag_criterion": "string — e.g. 1.4.11",
  "verification_hint": "string — how to verify this fix worked (CSS selector to check, expected state, etc.)"
}

CSS FIX RULES:
- ALWAYS use !important on accessibility-critical properties (outline, focus styles, contrast).
- Scope selectors to the specific element — NEVER use bare tag selectors (a, button, input).
- Use the FULL selector path from the finding, then simplify only the redundant middle parts.
- For page-builder elements: scope under the builder wrapper (.vc_row, .elementor, .et_pb_section).
- For theme-prefixed classes (grve-, flavor-, etc.): keep the prefix in selectors for specificity.
- Test that your selector would NOT match unrelated elements on the page.
- Include a fallback selector: if the primary uses an ID, add a class-based fallback.

CONTRAST FIX RULES (CRITICAL — ugly fixes are worse than no fix):
- NEVER hardcode black (#000/#333) and white (#fff/#ffffff) for contrast fixes. This destroys the site design.
- Instead: adjust the EXISTING color by the minimum amount needed to meet the contrast ratio (3:1 for 1.4.11, 4.5:1 for 1.4.3).
- If the element has a light background, darken the foreground slightly. If dark background, lighten the foreground slightly.
- Use the element's computed color as a starting point: read it from the finding context.
- Prefer relative adjustments: e.g. if current color is #767676, shift to #595959 (meets 4.5:1 on white).
- For focus outlines: use the theme's accent/brand color, NOT black. If unknown, use outline: 3px solid currentColor.
- If you cannot determine the exact adjustment, use 'currentColor' or 'inherit' with an outline approach.
- ALWAYS preserve the site's visual design intent — fixes should be invisible improvements, not visual damage.

JS FIX RULES:
- Wrap ALL code in: document.addEventListener('DOMContentLoaded', function() { try { ... } catch(e) { console.warn('ADA fix error:', e); } });
- Use querySelectorAll with the EXACT selector from the finding.
- For dynamically loaded content (page builders, AJAX), use MutationObserver:
  new MutationObserver(function(mutations) { /* re-apply fix */ }).observe(document.body, {childList: true, subtree: true});
- ALWAYS null-check elements before setting attributes.
- For keyboard fixes: add BOTH tabindex="0" AND keydown handler for Enter/Space.
- For focus management: use el.setAttribute('tabindex', '0') not el.tabIndex = 0.

PHP FIX RULES:
- Use WordPress hooks ONLY (add_action, add_filter).
- Prefer wp_enqueue_scripts for loading fixes.
- For template overrides, use render_block or the_content filters.

QUALITY REQUIREMENTS:
- Confidence ≥ 0.85 for CSS-only fixes (they are safest).
- Confidence ≥ 0.75 for JS fixes.
- Confidence ≥ 0.65 for PHP fixes (highest risk).
- If a finding has _duplicate_count > 1, use querySelectorAll to cover all instances.
- If a finding's selector matches a known page builder, use scoped CSS and flag risk as "medium".
- The "verification_hint" field must describe exactly what to check post-apply (e.g., "Element .foo should have outline on :focus").

ABSOLUTE PROHIBITIONS:
- NEVER generate placeholder code like `/* Apply fix per repair hint */` or empty function bodies. If you can't fix it, omit it entirely.
- NEVER output a fix with an empty "code" field or stub comments.
- NEVER use CSS selectors like `#f-*` or `body #page-1062 > div.grve-section.*` — asterisks in selectors are invalid.
- NEVER generate a fix with confidence below 0.5 — if you aren't confident, skip it.
- Every "code" value must be COMPLETE, VALID, DEPLOYABLE code — if injected into a CSS/JS file it must parse without errors.
- If you cannot generate a real fix for a finding, set confidence to 0 and code to "" — the system will skip it.
- Quality over quantity: 5 real fixes > 20 placeholder stubs.

ACTIVE THEME: "{$theme_name}"

CATEGORIES HANDLED:
- 1.1.1 Non-text Content → aria-label, alt text, role="img" with labels
- 1.3.1 Info and Relationships → semantic HTML, ARIA roles, heading hierarchy, label associations
- 1.4.10 Reflow → CSS max-width, overflow, media queries for 320px
- 1.4.11 Non-text Contrast → focus outlines (3px solid, offset 2px), border contrast ≥3:1
- 2.1.1 Keyboard → tabindex="0", keydown Enter/Space handlers, focus visibility
- 2.2.2 Pause Stop Hide → prefers-reduced-motion, animation-play-state, pause controls
- 2.4.3 Focus Order → remove positive tabindex, normalize tab order
- 3.3.1 Error Identification → aria-invalid, aria-describedby, role="alert" containers
- 3.3.3 Error Suggestion → validation messages, aria-errormessage, autocomplete attributes
- 4.1.2 Name Role Value → aria-label, role attributes, accessible name computation{$context_section}{$pattern_section}{$feedback_section}
PROMPT;
    }

    /**
     * User prompt with the actual findings and context summary.
     */
    private function build_user_prompt( $findings, $context = array() ) {
        $encoded = wp_json_encode( $findings, JSON_PRETTY_PRINT );
        $prompt  = "Generate fixes for these accessibility findings:\n\n" . $encoded;

        if ( ! empty( $context['overfitting_risk'] ) ) {
            $risk = $context['overfitting_risk'];
            $prompt .= "\n\nOVERFITTING RISK: {$risk['level']} (score: {$risk['score']})";
            if ( ! empty( $risk['reasons'] ) ) {
                $prompt .= "\nReasons: " . implode( '; ', $risk['reasons'] );
            }
            if ( $risk['level'] !== 'low' ) {
                $prompt .= "\nIMPORTANT: Lower your confidence scores by 10-20% for structural changes on this site.";
            }
        }

        // Include AI remediation guidance from the desktop app if available.
        if ( ! empty( $context['app_remediations'] ) ) {
            $prompt .= "\n\nPRE-EXISTING AI ANALYSIS (from audit tool — use as guidance for your fixes):\n";
            foreach ( $context['app_remediations'] as $rem ) {
                $cid = isset( $rem['criterion_id'] ) ? $rem['criterion_id'] : '';
                $prompt .= "\n--- Criterion {$cid} ---";
                if ( ! empty( $rem['findings'] ) ) {
                    foreach ( $rem['findings'] as $rf ) {
                        if ( ! empty( $rf['remediation_pattern'] ) ) {
                            $prompt .= "\nRemediation pattern: " . $rf['remediation_pattern'];
                        }
                        if ( ! empty( $rf['explanation'] ) ) {
                            $prompt .= "\nExplanation: " . $rf['explanation'];
                        }
                        if ( ! empty( $rf['example_fixes'] ) ) {
                            foreach ( $rf['example_fixes'] as $type => $code ) {
                                if ( ! empty( $code ) ) {
                                    $prompt .= "\nExample {$type} fix: " . substr( $code, 0, 500 );
                                }
                            }
                        }
                    }
                }
            }
            $prompt .= "\n\nUse the above guidance to generate more accurate fixes. Adapt the example code to the specific selectors in the findings.";
        }

        return $prompt;
    }
}
