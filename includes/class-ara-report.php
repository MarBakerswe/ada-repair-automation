<?php
/**
 * Report — generates remediation reports (JSON + Markdown exports).
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class ARA_Report {

    private $run_id;

    public function __construct( $run_id ) {
        $this->run_id = $run_id;
    }

    /**
     * Build full remediation report data.
     *
     * @return array
     */
    public function build() {
        $run_id    = $this->run_id;
        $findings  = get_post_meta( $run_id, '_ara_findings', true );
        $plan      = get_post_meta( $run_id, '_ara_fix_plan', true );
        $status    = get_post_meta( $run_id, '_ara_status', true );
        $run_label = get_post_meta( $run_id, '_ara_run_id', true );
        $site_url  = get_post_meta( $run_id, '_ara_site_url', true );
        $timestamp = get_post_meta( $run_id, '_ara_timestamp', true );
        $pattern_data = get_post_meta( $run_id, '_ara_pattern_data', true );

        $total_findings = 0;
        if ( is_array( $findings ) ) {
            foreach ( $findings as $criterion => $list ) {
                $total_findings += count( $list );
            }
        }

        $report = array(
            'report_type'    => 'ada_repair_remediation',
            'generated_at'   => current_time( 'mysql' ),
            'plugin_version' => ARA_VERSION,
            'run_id'         => $run_label,
            'post_id'        => $run_id,
            'site_url'       => $site_url,
            'audit_date'     => $timestamp,
            'status'         => $status,
            'total_findings' => $total_findings,
            'criteria_count' => is_array( $findings ) ? count( $findings ) : 0,
        );

        if ( ! empty( $plan ) ) {
            $report['plan_summary'] = array(
                'generated_at'   => isset( $plan['generated_at'] ) ? $plan['generated_at'] : '',
                'total_fixes'    => isset( $plan['total_fixes'] ) ? $plan['total_fixes'] : 0,
                'accepted_count' => isset( $plan['accepted_count'] ) ? $plan['accepted_count'] : 0,
                'deferred_count' => isset( $plan['deferred_count'] ) ? $plan['deferred_count'] : 0,
                'risk_summary'   => isset( $plan['risk_summary'] ) ? $plan['risk_summary'] : array(),
                'scope_summary'  => isset( $plan['scope_summary'] ) ? $plan['scope_summary'] : array(),
            );

            // v3.0: Strategy summary.
            if ( isset( $plan['strategy_summary'] ) ) {
                $report['plan_summary']['strategy'] = $plan['strategy_summary'];
            }

            // v3.0: Content-level manual items.
            if ( ! empty( $plan['content_manual'] ) ) {
                $report['plan_summary']['content_manual_count'] = count( $plan['content_manual'] );
            }
        }

        // v3.0: Pattern metadata.
        if ( ! empty( $pattern_data ) ) {
            $report['pattern_analysis'] = array(
                'total_patterns' => ! empty( $pattern_data['patterns'] ) ? count( $pattern_data['patterns'] ) : 0,
                'strategy'       => isset( $pattern_data['strategy'] ) ? $pattern_data['strategy'] : array(),
            );

            // Include simplified pattern list (without full findings data to keep report manageable).
            if ( ! empty( $pattern_data['patterns'] ) ) {
                $simplified_patterns = array();
                foreach ( $pattern_data['patterns'] as $p ) {
                    $simplified_patterns[] = array(
                        'pattern_id'            => $p['pattern_id'],
                        'criterion'             => $p['criterion'],
                        'element_type'          => $p['element_type'],
                        'number_of_occurrences' => $p['number_of_occurrences'],
                        'pages_affected'        => $p['pages_affected'],
                        'scope'                 => $p['scope'],
                        'confidence_score'      => $p['confidence_score'],
                        'shared_selectors'      => isset( $p['shared_selectors'] ) ? $p['shared_selectors'] : array(),
                        'shared_classes'        => isset( $p['shared_classes'] ) ? $p['shared_classes'] : array(),
                    );
                }
                $report['pattern_analysis']['patterns'] = $simplified_patterns;
            }
        }

        $report['findings']  = $findings;
        $report['fix_plan']  = $plan;

        return $report;
    }

    /**
     * Generate Markdown report.
     *
     * @return string Markdown content.
     */
    public function to_markdown() {
        $data = $this->build();
        $md   = array();

        $md[] = '# ADA Repair Automation — Remediation Report';
        $md[] = '';
        $md[] = '| Field | Value |';
        $md[] = '|-------|-------|';
        $md[] = '| Run ID | ' . esc_html( $data['run_id'] ) . ' |';
        $md[] = '| Site | ' . esc_html( $data['site_url'] ) . ' |';
        $md[] = '| Audit Date | ' . esc_html( $data['audit_date'] ) . ' |';
        $md[] = '| Status | ' . esc_html( $data['status'] ) . ' |';
        $md[] = '| Total Findings | ' . intval( $data['total_findings'] ) . ' |';
        $md[] = '| WCAG Criteria | ' . intval( $data['criteria_count'] ) . ' |';
        $md[] = '| Report Generated | ' . esc_html( $data['generated_at'] ) . ' |';
        $md[] = '';

        if ( ! empty( $data['plan_summary'] ) ) {
            $ps = $data['plan_summary'];
            $md[] = '## Fix Plan Summary';
            $md[] = '';
            $md[] = '- **Total fixes generated:** ' . intval( $ps['total_fixes'] );
            $md[] = '- **Accepted (above threshold):** ' . intval( $ps['accepted_count'] );
            $md[] = '- **Deferred (below threshold):** ' . intval( $ps['deferred_count'] );

            if ( ! empty( $ps['risk_summary'] ) ) {
                $md[] = '- **Risk breakdown:** Low=' . intval( $ps['risk_summary']['low'] )
                        . ', Medium=' . intval( $ps['risk_summary']['medium'] )
                        . ', High=' . intval( $ps['risk_summary']['high'] );
            }

            if ( ! empty( $ps['scope_summary'] ) ) {
                $ss = $ps['scope_summary'];
                $md[] = '- **Scope breakdown:** Global=' . intval( isset( $ss['GLOBAL'] ) ? $ss['GLOBAL'] : 0 )
                        . ', Template=' . intval( isset( $ss['TEMPLATE'] ) ? $ss['TEMPLATE'] : 0 )
                        . ', Instance=' . intval( isset( $ss['INSTANCE'] ) ? $ss['INSTANCE'] : 0 );
            }

            if ( ! empty( $ps['strategy'] ) ) {
                $st = $ps['strategy'];
                $md[] = '';
                $md[] = '### Global Strategy';
                $md[] = '';
                $md[] = sprintf(
                    '- **%d** findings resolved via theme-level patch',
                    intval( isset( $st['global_findings_covered'] ) ? $st['global_findings_covered'] : 0 )
                );
                $md[] = sprintf(
                    '- **%d** findings resolved via template override',
                    intval( isset( $st['template_findings_covered'] ) ? $st['template_findings_covered'] : 0 )
                );
                $md[] = sprintf(
                    '- **%d** findings require manual review',
                    intval( isset( $st['content_manual_count'] ) ? $st['content_manual_count'] : 0 )
                );
                $md[] = sprintf(
                    '- **Coverage:** %s%%',
                    isset( $st['coverage_percentage'] ) ? $st['coverage_percentage'] : '0'
                );
            }
            $md[] = '';
        }

        // Pattern analysis section.
        if ( ! empty( $data['pattern_analysis'] ) && ! empty( $data['pattern_analysis']['patterns'] ) ) {
            $md[] = '## Pattern Analysis';
            $md[] = '';
            $md[] = '| Pattern | Criterion | Type | Occurrences | Pages | Scope | Confidence |';
            $md[] = '|---------|-----------|------|-------------|-------|-------|------------|';

            foreach ( $data['pattern_analysis']['patterns'] as $p ) {
                $md[] = sprintf(
                    '| %s | %s | %s | %d | %d | %s | %s%% |',
                    esc_html( $p['pattern_id'] ),
                    esc_html( $p['criterion'] ),
                    esc_html( ucfirst( $p['element_type'] ) ),
                    intval( $p['number_of_occurrences'] ),
                    intval( $p['pages_affected'] ),
                    esc_html( $p['scope'] ),
                    round( (float) $p['confidence_score'] * 100 )
                );
            }
            $md[] = '';
        }

        // Findings by criterion.
        if ( ! empty( $data['findings'] ) && is_array( $data['findings'] ) ) {
            $md[] = '## Findings by WCAG Criterion';
            $md[] = '';

            foreach ( $data['findings'] as $criterion => $findings_list ) {
                $md[] = '### ' . esc_html( $criterion );
                $md[] = '';
                $md[] = '| # | Severity | Page | Selector | Description |';
                $md[] = '|---|----------|------|----------|-------------|';

                foreach ( $findings_list as $i => $f ) {
                    $md[] = sprintf(
                        '| %d | %s | %s | `%s` | %s |',
                        $i + 1,
                        esc_html( $f['severity'] ),
                        esc_html( $f['page_url'] ),
                        esc_html( substr( $f['selector'], 0, 50 ) ),
                        esc_html( substr( $f['description'], 0, 80 ) )
                    );
                }
                $md[] = '';
            }
        }

        return implode( "\n", $md );
    }

    /**
     * Generate JSON report.
     *
     * @return string JSON string.
     */
    public function to_json() {
        return wp_json_encode( $this->build(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
    }

    /**
     * Save report artifacts to the run directory.
     */
    public function save_to_run_dir() {
        $run_dir = ARA_Child_Theme::get_run_dir( $this->run_id );
        if ( is_wp_error( $run_dir ) ) {
            return $run_dir;
        }

        ARA_Child_Theme::write_file( $run_dir . '/evidence-index.json', $this->to_json() );
        ARA_Child_Theme::write_file( $run_dir . '/report.md', $this->to_markdown() );

        return true;
    }
}
