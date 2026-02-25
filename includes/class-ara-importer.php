<?php
/**
 * Importer — validates incoming JSON audit reports and stores them as ada_audit_run CPTs.
 *
 * Supports two report formats:
 *   1. "app" format — from the ADA-CEO Electron desktop app (schema_version, metadata, nested findings with issues[])
 *   2. "legacy" format — original plugin format (run_id, criteria_findings with flat finding objects)
 *
 * The importer auto-detects the format and normalizes everything to the plugin's
 * internal structure before storing.
 *
 * @since 3.0.0  Legacy format support.
 * @since 3.1.0  App format auto-detection and transformation.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class ARA_Importer {

    /**
     * Map camelCase criterion keys from the app to WCAG 2.2 IDs.
     */
    private $criterion_key_map = array(
        'nonTextContent'      => '1.1.1',
        'infoRelationships'   => '1.3.1',
        'reflow'              => '1.4.10',
        'nonTextContrast'     => '1.4.11',
        'keyboard'            => '2.1.1',
        'pauseStopHide'       => '2.2.2',
        'focusOrder'          => '2.4.3',
        'errorIdentification' => '3.3.1',
        'errorSuggestion'     => '3.3.3',
        'nameRoleValue'       => '4.1.2',
    );

    /**
     * Map app severity labels to plugin-internal severity labels.
     * Plugin CSS/UI uses: critical, high, medium, low.
     * App uses: critical, major, minor, info.
     */
    private $severity_map = array(
        'critical' => 'critical',
        'major'    => 'high',
        'minor'    => 'medium',
        'info'     => 'low',
        // Pass through values already in plugin format.
        'high'     => 'high',
        'medium'   => 'medium',
        'low'      => 'low',
    );

    /**
     * Import raw JSON string.
     *
     * @param  string $raw_json Raw JSON content.
     * @return array|WP_Error   Array with run post ID on success.
     */
    public function import( $raw_json ) {
        $data = json_decode( $raw_json, true );

        if ( json_last_error() !== JSON_ERROR_NONE ) {
            return new WP_Error( 'json_parse', __( 'Invalid JSON: ', 'ada-repair' ) . json_last_error_msg() );
        }

        // Detect format and transform if needed.
        $format = $this->detect_format( $data );

        if ( 'unknown' === $format ) {
            return new WP_Error( 'format', __( 'Unrecognized report format. Expected either an ADA-CEO app report, automation report, or a legacy audit report with run_id and criteria_findings.', 'ada-repair' ) );
        }

        // ─── Automation Report (v3.1 dual-report format) ────────
        if ( 'automation' === $format ) {
            return $this->import_automation_report( $data );
        }

        // Validate schema version for app-format reports.
        if ( 'app' === $format && ! empty( $data['schema_version'] ) ) {
            $schema_version = $data['schema_version'];
            $major = intval( explode( '.', $schema_version )[0] );
            // Reject schema versions we don't support (future-proofing).
            if ( $major > 3 ) {
                return new WP_Error( 'schema_version', sprintf(
                    /* translators: %s: schema version */
                    __( 'Unsupported schema version: %s. This plugin supports schema versions up to 3.x. Please update the plugin.', 'ada-repair' ),
                    $schema_version
                ) );
            }
        }

        // Keep original data for extracting app-specific metadata.
        $original_data = $data;

        // Transform app format to internal format.
        if ( 'app' === $format ) {
            $data = $this->transform_app_format( $data );
            if ( is_wp_error( $data ) ) {
                return $data;
            }
        }

        // Validate schema (internal format).
        $validation = $this->validate_schema( $data );
        if ( is_wp_error( $validation ) ) {
            return $validation;
        }

        // Normalize / fill defaults.
        $data = $this->normalize( $data );

        // Check for duplicate run_id.
        $existing = $this->find_existing_run( $data['run_id'] );
        if ( $existing ) {
            return new WP_Error( 'duplicate', sprintf(
                /* translators: %s: run_id */
                __( 'Audit run "%s" has already been imported (Post #%d).', 'ada-repair' ),
                $data['run_id'],
                $existing
            ) );
        }

        // Create CPT.
        $post_id = wp_insert_post( array(
            'post_type'   => 'ada_audit_run',
            'post_status' => 'publish',
            'post_title'  => sprintf( 'Audit Run — %s', sanitize_text_field( $data['run_id'] ) ),
        ) );

        if ( is_wp_error( $post_id ) ) {
            return $post_id;
        }

        // Store core meta.
        update_post_meta( $post_id, '_ara_run_id', sanitize_text_field( $data['run_id'] ) );
        update_post_meta( $post_id, '_ara_timestamp', sanitize_text_field( $data['timestamp'] ) );
        update_post_meta( $post_id, '_ara_site_url', esc_url_raw( $data['site_url'] ) );
        update_post_meta( $post_id, '_ara_pages', $data['pages'] );
        update_post_meta( $post_id, '_ara_findings', $data['criteria_findings'] );
        update_post_meta( $post_id, '_ara_status', 'imported' );
        update_post_meta( $post_id, '_ara_source_format', $format );

        // Stats.
        $total_findings = 0;
        foreach ( $data['criteria_findings'] as $criterion => $findings ) {
            $total_findings += count( $findings );
        }
        update_post_meta( $post_id, '_ara_total_findings', $total_findings );
        update_post_meta( $post_id, '_ara_criteria_count', count( $data['criteria_findings'] ) );

        // ─── App-specific metadata ──────────────────────────────
        if ( 'app' === $format ) {
            // Store AI remediations for use in fix plan generation.
            if ( ! empty( $original_data['aiRemediations'] ) ) {
                update_post_meta( $post_id, '_ara_ai_remediations', $original_data['aiRemediations'] );
            }

            // Store the AI narrative report text.
            if ( ! empty( $original_data['aiReport'] ) ) {
                update_post_meta( $post_id, '_ara_ai_report', $original_data['aiReport'] );
            }

            // Store the app's computed summary (score, severity breakdown).
            if ( ! empty( $original_data['summary'] ) ) {
                update_post_meta( $post_id, '_ara_app_summary', $original_data['summary'] );
            }

            // ─── Pattern Clusters (v3.0.0) ──────────────────────
            if ( ! empty( $original_data['supports_pattern_clusters'] ) &&
                 ! empty( $original_data['pattern_clusters'] ) &&
                 is_array( $original_data['pattern_clusters'] ) ) {
                update_post_meta( $post_id, '_ara_pattern_clusters', $original_data['pattern_clusters'] );
                update_post_meta( $post_id, '_ara_supports_pattern_clusters', true );

                // Log import diagnostics.
                $global_count = 0;
                $template_count = 0;
                foreach ( $original_data['pattern_clusters'] as $pc ) {
                    if ( isset( $pc['recommended_scope'] ) ) {
                        if ( 'global' === $pc['recommended_scope'] ) $global_count++;
                        elseif ( 'template' === $pc['recommended_scope'] ) $template_count++;
                    }
                }
                update_post_meta( $post_id, '_ara_pattern_stats', array(
                    'total'    => count( $original_data['pattern_clusters'] ),
                    'global'   => $global_count,
                    'template' => $template_count,
                ) );
            }

            // Store app metadata (model, audit duration, evidence capture settings).
            $app_meta = array(
                'schema_version'    => isset( $original_data['schema_version'] ) ? $original_data['schema_version'] : '',
                'generator_version' => isset( $original_data['generator_version'] ) ? $original_data['generator_version'] : '',
                'crawl_mode'        => isset( $original_data['metadata']['crawlMode'] ) ? $original_data['metadata']['crawlMode'] : '',
                'pages_audited'     => isset( $original_data['metadata']['pagesAudited'] ) ? (int) $original_data['metadata']['pagesAudited'] : 0,
                'audit_duration'    => isset( $original_data['metadata']['auditDuration'] ) ? (int) $original_data['metadata']['auditDuration'] : 0,
                'score'             => isset( $original_data['summary']['score'] ) ? (int) $original_data['summary']['score'] : null,
            );

            if ( ! empty( $original_data['aiMetadata'] ) ) {
                $app_meta['ai_model']    = isset( $original_data['aiMetadata']['model_name'] ) ? $original_data['aiMetadata']['model_name'] : '';
                $app_meta['ai_tokens']   = isset( $original_data['aiMetadata']['total_tokens'] ) ? (int) $original_data['aiMetadata']['total_tokens'] : 0;
                $app_meta['ai_duration'] = isset( $original_data['aiMetadata']['duration_seconds'] ) ? (int) $original_data['aiMetadata']['duration_seconds'] : 0;
            }

            if ( ! empty( $original_data['siteMetadata'] ) ) {
                $app_meta['site_title'] = isset( $original_data['siteMetadata']['title'] ) ? $original_data['siteMetadata']['title'] : '';
                $app_meta['site_lang']  = isset( $original_data['siteMetadata']['lang'] ) ? $original_data['siteMetadata']['lang'] : '';
            }

            update_post_meta( $post_id, '_ara_app_metadata', $app_meta );

            // Store page breakdowns (rich per-page scoring data).
            if ( ! empty( $original_data['page_breakdowns'] ) ) {
                update_post_meta( $post_id, '_ara_page_breakdowns', $original_data['page_breakdowns'] );
            }
        }

        // Build response message.
        $message = sprintf(
            /* translators: 1: number of findings, 2: number of criteria */
            __( 'Imported %1$d findings across %2$d WCAG criteria.', 'ada-repair' ),
            $total_findings,
            count( $data['criteria_findings'] )
        );

        if ( 'app' === $format ) {
            $extras = array();
            if ( ! empty( $original_data['aiRemediations'] ) ) {
                $extras[] = sprintf(
                    __( '%d AI remediation sets included', 'ada-repair' ),
                    count( $original_data['aiRemediations'] )
                );
            }
            if ( ! empty( $original_data['summary']['score'] ) ) {
                $extras[] = sprintf(
                    __( 'audit score: %d/100', 'ada-repair' ),
                    intval( $original_data['summary']['score'] )
                );
            }
            if ( ! empty( $original_data['pattern_clusters'] ) ) {
                $extras[] = sprintf(
                    __( '%d structural patterns detected', 'ada-repair' ),
                    count( $original_data['pattern_clusters'] )
                );
            }
            if ( ! empty( $extras ) ) {
                $message .= ' (' . implode( ', ', $extras ) . ')';
            }
        }

        return array(
            'post_id'        => $post_id,
            'run_id'         => $data['run_id'],
            'total_findings' => $total_findings,
            'criteria_count' => count( $data['criteria_findings'] ),
            'pages_count'    => count( $data['pages'] ),
            'source_format'  => $format,
            'message'        => $message,
        );
    }

    /* ══════════════════════════════════════════════════════════════
       FORMAT DETECTION
       ══════════════════════════════════════════════════════════════ */

    /**
     * Auto-detect the report format.
     *
     * @param  array  $data Decoded JSON.
     * @return string 'automation' | 'app' | 'legacy' | 'unknown'
     */
    private function detect_format( $data ) {
        if ( ! is_array( $data ) ) {
            return 'unknown';
        }

        // ── Automation report format (v3.1 dual-report) ─────────
        if ( isset( $data['report_type'] ) && 'automation' === $data['report_type'] ) {
            return 'automation';
        }
        if ( isset( $data['pattern_groups'] ) && isset( $data['fix_scope_recommendations'] ) ) {
            return 'automation';
        }

        // ── App format markers ──────────────────────────────────
        if ( isset( $data['schema_version'] ) && isset( $data['metadata']['runId'] ) ) {
            return 'app';
        }
        if ( isset( $data['metadata'] ) && is_array( $data['metadata'] ) &&
             ( isset( $data['metadata']['runId'] ) || isset( $data['metadata']['url'] ) ) ) {
            return 'app';
        }

        // ── Legacy format markers ───────────────────────────────
        if ( isset( $data['run_id'] ) && isset( $data['criteria_findings'] ) ) {
            return 'legacy';
        }

        // ── Structural detection via findings shape ─────────────
        if ( isset( $data['findings'] ) && is_array( $data['findings'] ) ) {
            foreach ( $data['findings'] as $key => $group ) {
                if ( ! is_array( $group ) || empty( $group ) ) {
                    continue;
                }
                $first = reset( $group );
                if ( ! is_array( $first ) ) {
                    continue;
                }
                // App format: CriterionFinding objects with issues[] array.
                if ( isset( $first['issues'] ) && is_array( $first['issues'] ) ) {
                    return 'app';
                }
                if ( isset( $first['criterion'] ) && is_array( $first['criterion'] ) ) {
                    return 'app';
                }
                // Legacy format: flat finding objects.
                if ( isset( $first['finding_id'] ) && isset( $first['criterion_id'] ) ) {
                    return 'legacy';
                }
            }
        }

        // Has criteria_findings at top level → legacy.
        if ( isset( $data['criteria_findings'] ) && is_array( $data['criteria_findings'] ) ) {
            return 'legacy';
        }

        return 'unknown';
    }

    /* ══════════════════════════════════════════════════════════════
       APP FORMAT → INTERNAL FORMAT TRANSFORMATION
       ══════════════════════════════════════════════════════════════ */

    /**
     * Transform an ADA-CEO app-format report into the plugin's internal structure.
     *
     * App format:
     *   metadata.runId, metadata.url, metadata.timestamp
     *   pages: [{url, title, statusCode, viewport, timestamp}]
     *   findings: { nonTextContent: [{page, criterion:{id,name,key}, issues:[…]}] }
     *
     * Plugin format:
     *   run_id, site_url, timestamp
     *   pages: [{url, title}]
     *   criteria_findings: { "1.1.1": [{finding_id, criterion_id, severity, page_url, selector, …}] }
     *
     * @param  array          $data Full app-format report data.
     * @return array|WP_Error Transformed data in internal format.
     */
    private function transform_app_format( $data ) {
        $meta = isset( $data['metadata'] ) ? $data['metadata'] : array();

        $result = array(
            'run_id'            => isset( $meta['runId'] ) ? $meta['runId'] : ( 'audit-' . time() ),
            'timestamp'         => isset( $meta['timestamp'] ) ? $meta['timestamp'] : current_time( 'mysql' ),
            'site_url'          => isset( $meta['url'] ) ? $meta['url'] : '',
            'pages'             => array(),
            'criteria_findings' => array(),
        );

        // ── Transform pages ─────────────────────────────────────
        if ( ! empty( $data['pages'] ) && is_array( $data['pages'] ) ) {
            foreach ( $data['pages'] as $page ) {
                $result['pages'][] = array(
                    'url'   => isset( $page['url'] ) ? $page['url'] : '',
                    'title' => isset( $page['title'] ) ? $page['title'] : '',
                );
            }
        }

        // Fallback: at least one page entry from metadata URL.
        if ( empty( $result['pages'] ) && ! empty( $result['site_url'] ) ) {
            $site_title = ! empty( $data['siteMetadata']['title'] ) ? $data['siteMetadata']['title'] : 'Home';
            $result['pages'][] = array(
                'url'   => $result['site_url'],
                'title' => $site_title,
            );
        }

        // ── Transform findings ──────────────────────────────────
        $findings_source = isset( $data['findings'] ) && is_array( $data['findings'] ) ? $data['findings'] : null;

        if ( null === $findings_source ) {
            return new WP_Error( 'no_findings', __( 'Report contains no findings data.', 'ada-repair' ) );
        }

        $finding_counter = 0;

        foreach ( $findings_source as $criterion_key => $criterion_findings ) {
            if ( ! is_array( $criterion_findings ) ) {
                continue;
            }

            foreach ( $criterion_findings as $cf ) {
                if ( ! is_array( $cf ) ) {
                    continue;
                }

                // Resolve the WCAG criterion ID.
                $wcag_id = $this->resolve_wcag_id( $criterion_key, $cf );

                if ( ! isset( $result['criteria_findings'][ $wcag_id ] ) ) {
                    $result['criteria_findings'][ $wcag_id ] = array();
                }

                // Page URL for this finding group.
                $page_url = isset( $cf['page'] ) ? $cf['page'] : '';

                // Get the issues array.
                $issues = isset( $cf['issues'] ) && is_array( $cf['issues'] ) ? $cf['issues'] : array();

                // Handle flat finding objects (no nested issues array).
                if ( empty( $issues ) && ( isset( $cf['severity'] ) || isset( $cf['message'] ) || isset( $cf['rule_triggered'] ) ) ) {
                    $issues   = array( $cf );
                    $page_url = isset( $cf['page_url'] ) ? $cf['page_url'] : $page_url;
                }

                foreach ( $issues as $issue ) {
                    if ( ! is_array( $issue ) ) {
                        continue;
                    }

                    $finding_counter++;

                    // ── Map severity ─────────────────────────
                    $raw_severity = isset( $issue['severity'] ) ? strtolower( $issue['severity'] ) : 'low';
                    $severity     = isset( $this->severity_map[ $raw_severity ] ) ? $this->severity_map[ $raw_severity ] : $raw_severity;

                    // ── Extract selector ─────────────────────
                    $selector = $this->extract_selector( $issue );

                    // ── Extract element summary ──────────────
                    $element_summary = '';
                    if ( ! empty( $issue['element_context']['html_excerpt'] ) ) {
                        $element_summary = $issue['element_context']['html_excerpt'];
                    } elseif ( ! empty( $issue['element_summary'] ) ) {
                        $element_summary = $issue['element_summary'];
                    } elseif ( ! empty( $issue['element_context'] ) && is_array( $issue['element_context'] ) ) {
                        $element_summary = $this->build_element_summary( $issue['element_context'] );
                    }

                    // ── Extract description / evidence ───────
                    $description = '';
                    if ( ! empty( $issue['message'] ) ) {
                        $description = $issue['message'];
                    } elseif ( ! empty( $issue['description'] ) ) {
                        $description = $issue['description'];
                    }

                    $evidence = '';
                    if ( ! empty( $issue['detail'] ) ) {
                        $evidence = $issue['detail'];
                    } elseif ( ! empty( $issue['evidence'] ) ) {
                        $evidence = $issue['evidence'];
                    }
                    if ( empty( $evidence ) ) {
                        $evidence = $description; // Fallback.
                    }

                    // ── Extract confidence ───────────────────
                    $confidence = 0.5;
                    if ( isset( $issue['automation_confidence'] ) ) {
                        $confidence = (float) $issue['automation_confidence'];
                    } elseif ( isset( $issue['confidence'] ) ) {
                        $confidence = (float) $issue['confidence'];
                    }

                    // ── Build normalized finding ─────────────
                    $finding = array(
                        'finding_id'         => 'f-' . str_pad( $finding_counter, 4, '0', STR_PAD_LEFT ),
                        'criterion_id'       => $wcag_id,
                        'severity'           => $severity,
                        'page_url'           => $page_url,
                        'selector'           => $selector,
                        'element_summary'    => $element_summary,
                        'evidence'           => $evidence,
                        'description'        => $description,
                        'confidence'         => $confidence,
                        'needs_human_review' => ! empty( $issue['needs_human_review'] ),
                        'rule_triggered'     => isset( $issue['rule_triggered'] ) ? $issue['rule_triggered'] : '',
                    );

                    // Optional enrichments.
                    if ( ! empty( $issue['screenshot_ref'] ) ) {
                        $finding['screenshot_ref'] = $issue['screenshot_ref'];
                    }
                    if ( ! empty( $issue['element_context']['bounding_box'] ) ) {
                        $finding['bounding_box'] = $issue['element_context']['bounding_box'];
                    }
                    if ( ! empty( $issue['interaction_log'] ) ) {
                        $finding['interaction_log'] = $issue['interaction_log'];
                    }

                    $result['criteria_findings'][ $wcag_id ][] = $finding;
                }
            }
        }

        if ( empty( $result['criteria_findings'] ) ) {
            return new WP_Error( 'no_findings', __( 'No findings could be extracted from the report. The findings structure may be empty or unrecognized.', 'ada-repair' ) );
        }

        return $result;
    }

    /**
     * Resolve the WCAG criterion ID from a key and finding data.
     *
     * @param  string $key     Criterion key (camelCase or WCAG ID).
     * @param  array  $finding Finding data (may contain criterion.id).
     * @return string WCAG criterion ID (e.g. "1.1.1").
     */
    private function resolve_wcag_id( $key, $finding ) {
        // Explicit criterion.id from the app.
        if ( ! empty( $finding['criterion']['id'] ) ) {
            return $finding['criterion']['id'];
        }
        // Already a WCAG-format ID.
        if ( preg_match( '/^\d+\.\d+\.\d+$/', $key ) ) {
            return $key;
        }
        // Map camelCase to WCAG ID.
        if ( isset( $this->criterion_key_map[ $key ] ) ) {
            return $this->criterion_key_map[ $key ];
        }
        // Flat criterion_id field.
        if ( ! empty( $finding['criterion_id'] ) ) {
            return $finding['criterion_id'];
        }
        // Last resort.
        return $key;
    }

    /**
     * Extract a flat CSS selector string from various formats.
     *
     * @param  array  $issue Issue data.
     * @return string CSS selector string.
     */
    private function extract_selector( $issue ) {
        $selector = isset( $issue['selector'] ) ? $issue['selector'] : '';

        if ( is_array( $selector ) ) {
            if ( ! empty( $selector['css'] ) ) {
                return $selector['css'];
            }
            if ( ! empty( $selector['xpath'] ) ) {
                return $selector['xpath'];
            }
            return '';
        }

        return (string) $selector;
    }

    /**
     * Build an element_summary string from element_context data.
     *
     * @param  array  $context Element context from the app.
     * @return string HTML-like element summary.
     */
    private function build_element_summary( $context ) {
        if ( empty( $context['tag'] ) ) {
            return '';
        }

        $tag   = $context['tag'];
        $attrs = '';

        if ( ! empty( $context['attributes'] ) && is_array( $context['attributes'] ) ) {
            foreach ( $context['attributes'] as $attr => $value ) {
                $truncated = strlen( $value ) > 60 ? substr( $value, 0, 57 ) . '...' : $value;
                $attrs    .= sprintf( ' %s="%s"', esc_attr( $attr ), esc_attr( $truncated ) );
            }
        }

        if ( ! empty( $context['role'] ) ) {
            $attrs .= sprintf( ' role="%s"', esc_attr( $context['role'] ) );
        }

        return '<' . $tag . $attrs . '>';
    }

    /* ══════════════════════════════════════════════════════════════
       AUTOMATION REPORT IMPORT (v3.1 Dual-Report Architecture)
       ══════════════════════════════════════════════════════════════ */

    /**
     * Import an automation_report.json — the machine-optimized report from the desktop app.
     *
     * This format contains pattern groups, fix scope recommendations, recurrence
     * intelligence, simplified selectors, and repair hints. It is NOT a copy of the
     * human-readable report — it's a specialized abstraction layer for the repair plugin.
     *
     * @param  array $data Decoded automation report JSON.
     * @return array|WP_Error Result array on success.
     */
    private function import_automation_report( $data ) {
        // Validate required fields.
        if ( empty( $data['metadata']['runId'] ) ) {
            return new WP_Error( 'schema', __( 'Automation report missing metadata.runId.', 'ada-repair' ) );
        }
        if ( empty( $data['pattern_groups'] ) || ! is_array( $data['pattern_groups'] ) ) {
            return new WP_Error( 'schema', __( 'Automation report missing pattern_groups.', 'ada-repair' ) );
        }

        $meta   = $data['metadata'];
        $run_id_str = sanitize_text_field( $meta['runId'] );

        // Check for duplicate.
        $existing = $this->find_existing_run( $run_id_str );
        if ( $existing ) {
            // If the run already exists (imported via human report), attach automation data.
            return $this->attach_automation_data( $existing, $data );
        }

        // Create CPT for standalone automation report import.
        $post_id = wp_insert_post( array(
            'post_type'   => 'ada_audit_run',
            'post_status' => 'publish',
            'post_title'  => sprintf( 'Audit Run — %s (automation)', $run_id_str ),
        ) );

        if ( is_wp_error( $post_id ) ) {
            return $post_id;
        }

        // Store core meta.
        update_post_meta( $post_id, '_ara_run_id', $run_id_str );
        update_post_meta( $post_id, '_ara_timestamp', sanitize_text_field( isset( $meta['timestamp'] ) ? $meta['timestamp'] : current_time( 'mysql' ) ) );
        update_post_meta( $post_id, '_ara_site_url', esc_url_raw( isset( $meta['url'] ) ? $meta['url'] : '' ) );
        update_post_meta( $post_id, '_ara_status', 'imported' );
        update_post_meta( $post_id, '_ara_source_format', 'automation' );

        // Store automation-specific data.
        $this->store_automation_data( $post_id, $data );

        // Build summary stats from pattern groups.
        $total_findings = 0;
        $criteria_set   = array();
        foreach ( $data['pattern_groups'] as $group ) {
            $total_findings += isset( $group['total_occurrences'] ) ? (int) $group['total_occurrences'] : 0;
            if ( ! empty( $group['wcag_criterion'] ) ) {
                $criteria_set[ $group['wcag_criterion'] ] = true;
            }
        }

        // Also count from summary if available.
        if ( ! empty( $data['summary']['totalIssues'] ) ) {
            $total_findings = max( $total_findings, (int) $data['summary']['totalIssues'] );
        }

        update_post_meta( $post_id, '_ara_total_findings', $total_findings );
        update_post_meta( $post_id, '_ara_criteria_count', count( $criteria_set ) );

        // Store pages if available.
        $pages = array();
        if ( ! empty( $meta['url'] ) ) {
            $pages[] = array( 'url' => $meta['url'], 'title' => '' );
        }
        update_post_meta( $post_id, '_ara_pages', $pages );

        // Build minimal findings structure from pattern groups for downstream compatibility.
        $criteria_findings = $this->build_findings_from_patterns( $data['pattern_groups'] );
        update_post_meta( $post_id, '_ara_findings', $criteria_findings );

        // Store app metadata.
        $app_meta = array(
            'schema_version'    => isset( $data['schema_version'] ) ? $data['schema_version'] : '',
            'generator_version' => isset( $data['generator_version'] ) ? $data['generator_version'] : '',
            'pages_audited'     => isset( $meta['pagesAudited'] ) ? (int) $meta['pagesAudited'] : 0,
            'audit_duration'    => isset( $meta['auditDuration'] ) ? (int) $meta['auditDuration'] : 0,
            'score'             => isset( $data['summary']['score'] ) ? (int) $data['summary']['score'] : null,
        );
        update_post_meta( $post_id, '_ara_app_metadata', $app_meta );

        if ( ! empty( $data['summary'] ) ) {
            update_post_meta( $post_id, '_ara_app_summary', $data['summary'] );
        }

        // Build response.
        $pattern_count  = count( $data['pattern_groups'] );
        $global_count   = 0;
        foreach ( $data['pattern_groups'] as $g ) {
            if ( ! empty( $g['global_candidate'] ) ) $global_count++;
        }

        $message = sprintf(
            __( 'Imported automation report: %1$d pattern groups (%2$d global candidates), %3$d total findings.', 'ada-repair' ),
            $pattern_count,
            $global_count,
            $total_findings
        );

        return array(
            'post_id'        => $post_id,
            'run_id'         => $run_id_str,
            'total_findings' => $total_findings,
            'criteria_count' => count( $criteria_set ),
            'pages_count'    => count( $pages ),
            'source_format'  => 'automation',
            'pattern_groups' => $pattern_count,
            'global_candidates' => $global_count,
            'message'        => $message,
        );
    }

    /**
     * Attach automation data to an existing run (imported via human report first).
     *
     * @param  int   $post_id Existing post ID.
     * @param  array $data    Automation report data.
     * @return array Result.
     */
    private function attach_automation_data( $post_id, $data ) {
        $this->store_automation_data( $post_id, $data );

        // Update source format to indicate both reports are available.
        $existing_format = get_post_meta( $post_id, '_ara_source_format', true );
        if ( 'automation' !== $existing_format ) {
            update_post_meta( $post_id, '_ara_source_format', $existing_format . '+automation' );
        }

        $pattern_count = count( $data['pattern_groups'] );
        $message = sprintf(
            __( 'Automation data attached to existing run (Post #%1$d): %2$d pattern groups.', 'ada-repair' ),
            $post_id,
            $pattern_count
        );

        return array(
            'post_id'        => $post_id,
            'run_id'         => get_post_meta( $post_id, '_ara_run_id', true ),
            'source_format'  => get_post_meta( $post_id, '_ara_source_format', true ),
            'pattern_groups' => $pattern_count,
            'message'        => $message,
            'attached'       => true,
        );
    }

    /**
     * Store automation-specific data as post meta.
     *
     * @param int   $post_id Post ID.
     * @param array $data    Automation report data.
     */
    private function store_automation_data( $post_id, $data ) {
        // Pattern groups.
        if ( ! empty( $data['pattern_groups'] ) ) {
            update_post_meta( $post_id, '_ara_automation_pattern_groups', $data['pattern_groups'] );
        }

        // Fix scope recommendations.
        if ( ! empty( $data['fix_scope_recommendations'] ) ) {
            update_post_meta( $post_id, '_ara_fix_scope_recommendations', $data['fix_scope_recommendations'] );
        }

        // Recurrence intelligence.
        if ( ! empty( $data['recurrence_intelligence'] ) ) {
            update_post_meta( $post_id, '_ara_recurrence_intelligence', $data['recurrence_intelligence'] );
        }

        // Simplified selectors.
        if ( ! empty( $data['simplified_selectors'] ) ) {
            update_post_meta( $post_id, '_ara_simplified_selectors', $data['simplified_selectors'] );
        }

        // Repair hints.
        if ( ! empty( $data['repair_hints'] ) ) {
            update_post_meta( $post_id, '_ara_repair_hints', $data['repair_hints'] );
        }

        // Mark as having automation data.
        update_post_meta( $post_id, '_ara_has_automation_data', true );

        // Build pattern stats.
        $global_count = 0;
        $theme_count  = 0;
        $component_count = 0;
        $instance_count = 0;
        foreach ( ( $data['fix_scope_recommendations'] ?? array() ) as $rec ) {
            switch ( $rec['recommended_scope'] ?? '' ) {
                case 'theme': $theme_count++; break;
                case 'component': $component_count++; break;
                case 'instance': $instance_count++; break;
                case 'plugin': $instance_count++; break;
            }
        }
        foreach ( ( $data['pattern_groups'] ?? array() ) as $g ) {
            if ( ! empty( $g['global_candidate'] ) ) $global_count++;
        }

        update_post_meta( $post_id, '_ara_automation_stats', array(
            'total_patterns'   => count( $data['pattern_groups'] ?? array() ),
            'global_candidates' => $global_count,
            'theme_scope'      => $theme_count,
            'component_scope'  => $component_count,
            'instance_scope'   => $instance_count,
            'repair_hints'     => count( $data['repair_hints'] ?? array() ),
            'selectors'        => count( $data['simplified_selectors'] ?? array() ),
        ) );
    }

    /**
     * Build a minimal criteria_findings structure from pattern groups.
     * This ensures downstream compatibility with the existing fix plan and UI.
     *
     * @param  array $pattern_groups Pattern groups from automation report.
     * @return array criteria_findings keyed by WCAG ID.
     */
    private function build_findings_from_patterns( $pattern_groups ) {
        $findings = array();
        $counter  = 0;

        foreach ( $pattern_groups as $group ) {
            $wcag_id = isset( $group['wcag_criterion'] ) ? $group['wcag_criterion'] : 'unknown';

            if ( ! isset( $findings[ $wcag_id ] ) ) {
                $findings[ $wcag_id ] = array();
            }

            $count = isset( $group['total_occurrences'] ) ? (int) $group['total_occurrences'] : 1;
            $pages = isset( $group['pages'] ) ? $group['pages'] : array( '' );

            // Create one representative finding per pattern group per page.
            foreach ( $pages as $page_url ) {
                $counter++;
                $findings[ $wcag_id ][] = array(
                    'finding_id'         => 'f-' . str_pad( $counter, 4, '0', STR_PAD_LEFT ),
                    'criterion_id'       => $wcag_id,
                    'severity'           => isset( $this->severity_map[ $group['severity_highest'] ] ) ? $this->severity_map[ $group['severity_highest'] ] : 'medium',
                    'page_url'           => $page_url,
                    'selector'           => isset( $group['representative_selector'] ) ? $group['representative_selector'] : '',
                    'element_summary'    => '',
                    'evidence'           => isset( $group['fix_strategy_hint'] ) ? $group['fix_strategy_hint'] : '',
                    'description'        => sprintf(
                        'Pattern %s: %d occurrences of %s across %d page(s)',
                        $group['pattern_id'] ?? '',
                        $count,
                        $group['rule_triggered'] ?? 'unknown rule',
                        $group['pages_affected'] ?? 1
                    ),
                    'confidence'         => isset( $group['confidence_score'] ) ? (float) $group['confidence_score'] : 0.5,
                    'needs_human_review' => false,
                    'rule_triggered'     => isset( $group['rule_triggered'] ) ? $group['rule_triggered'] : '',
                    'pattern_id'         => isset( $group['pattern_id'] ) ? $group['pattern_id'] : '',
                    'pattern_scope'      => isset( $group['recommended_scope'] ) ? $group['recommended_scope'] : '',
                    'global_candidate'   => ! empty( $group['global_candidate'] ),
                );
            }
        }

        return $findings;
    }

    /* ══════════════════════════════════════════════════════════════
       VALIDATION
       ══════════════════════════════════════════════════════════════ */

    /**
     * Validate required schema shape (internal format).
     *
     * @param  array         $data Normalized data.
     * @return true|WP_Error
     */
    private function validate_schema( $data ) {
        if ( ! is_array( $data ) ) {
            return new WP_Error( 'schema', __( 'Report must be a JSON object.', 'ada-repair' ) );
        }

        $required = array( 'run_id', 'timestamp', 'site_url', 'pages', 'criteria_findings' );
        foreach ( $required as $key ) {
            if ( ! isset( $data[ $key ] ) ) {
                return new WP_Error( 'schema', sprintf(
                    /* translators: %s: key name */
                    __( 'Missing required key: "%s".', 'ada-repair' ),
                    $key
                ) );
            }
        }

        if ( ! is_array( $data['pages'] ) || empty( $data['pages'] ) ) {
            return new WP_Error( 'schema', __( '"pages" must be a non-empty array.', 'ada-repair' ) );
        }

        if ( ! is_array( $data['criteria_findings'] ) || empty( $data['criteria_findings'] ) ) {
            return new WP_Error( 'schema', __( 'No criteria findings found in the report.', 'ada-repair' ) );
        }

        // Lightweight finding validation — only require the essentials.
        foreach ( $data['criteria_findings'] as $criterion => $findings ) {
            if ( ! is_array( $findings ) ) {
                return new WP_Error( 'schema', sprintf(
                    /* translators: %s: criterion */
                    __( 'Findings for criterion "%s" must be an array.', 'ada-repair' ),
                    $criterion
                ) );
            }
            foreach ( $findings as $idx => $finding ) {
                if ( empty( $finding['finding_id'] ) ) {
                    return new WP_Error( 'schema', sprintf(
                        __( 'Finding #%1$d under criterion "%2$s" is missing "finding_id".', 'ada-repair' ),
                        $idx,
                        $criterion
                    ) );
                }
                if ( empty( $finding['description'] ) && empty( $finding['evidence'] ) ) {
                    return new WP_Error( 'schema', sprintf(
                        __( 'Finding #%1$d under criterion "%2$s" has no description or evidence.', 'ada-repair' ),
                        $idx,
                        $criterion
                    ) );
                }
            }
        }

        return true;
    }

    /**
     * Normalize data — fill in defaults for optional fields.
     *
     * @param  array $data Internal-format data.
     * @return array Normalized data.
     */
    private function normalize( $data ) {
        foreach ( $data['criteria_findings'] as $criterion => &$findings ) {
            foreach ( $findings as &$f ) {
                $f = wp_parse_args( $f, array(
                    'finding_id'         => 'f-' . wp_generate_uuid4(),
                    'criterion_id'       => $criterion,
                    'severity'           => 'medium',
                    'page_url'           => '',
                    'selector'           => '',
                    'element_summary'    => '',
                    'evidence'           => '',
                    'description'        => '',
                    'confidence'         => 0.5,
                    'needs_human_review' => false,
                    'rule_triggered'     => '',
                ) );

                // Clamp confidence to [0, 1].
                $f['confidence'] = max( 0.0, min( 1.0, (float) $f['confidence'] ) );

                // Ensure severity is valid.
                $valid_severities = array( 'critical', 'high', 'medium', 'low' );
                if ( ! in_array( strtolower( $f['severity'] ), $valid_severities, true ) ) {
                    $f['severity'] = isset( $this->severity_map[ strtolower( $f['severity'] ) ] )
                        ? $this->severity_map[ strtolower( $f['severity'] ) ]
                        : 'medium';
                }
            }
        }

        return $data;
    }

    /**
     * Find existing CPT by run_id.
     *
     * @param  string    $run_id Run identifier.
     * @return int|false Post ID or false.
     */
    private function find_existing_run( $run_id ) {
        $query = new WP_Query( array(
            'post_type'      => 'ada_audit_run',
            'posts_per_page' => 1,
            'post_status'    => 'any',
            'meta_query'     => array( // phpcs:ignore
                array(
                    'key'   => '_ara_run_id',
                    'value' => sanitize_text_field( $run_id ),
                ),
            ),
            'fields'         => 'ids',
        ) );

        return $query->have_posts() ? $query->posts[0] : false;
    }
}
