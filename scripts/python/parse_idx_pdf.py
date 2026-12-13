import sys
import re
import json
import subprocess

def parse_idx_pdf(pdf_path):
    try:
        # Extract without layout to get text linearly
        result_no_layout = subprocess.run(['pdftotext', pdf_path, '-'], stdout=subprocess.PIPE, stderr=subprocess.PIPE, text=True, encoding='utf-8', errors='replace')
        # Extract with layout to get structured tables
        result_layout = subprocess.run(['pdftotext', '-layout', pdf_path, '-'], stdout=subprocess.PIPE, stderr=subprocess.PIPE, text=True, encoding='utf-8', errors='replace')
        
        if result_no_layout.returncode != 0:
            return {"error": f"Failed to read PDF. Return code: {result_no_layout.returncode}, Stderr: {result_no_layout.stderr}"}
            
        text = result_no_layout.stdout
        layout_text = result_layout.stdout
        
        data = {}
        
        # 1. Date
        date_match = re.search(r'([A-Za-z]+, \d{2} [A-Za-z]+ \d{4})', text)
        if date_match:
            data['date'] = date_match.group(1)
            
        # 2. IHSG Close & Change
        ihsg_match = re.search(r'IDX Composite Index \(IHSG\).*?([\d,]+\.\d+)\s+([+-][\d,]+\.\d+)\s*\(([+-]?[\d,]+\.\d+)%\)', layout_text, re.DOTALL)
        if ihsg_match:
            data['ihsg_close'] = float(ihsg_match.group(1).replace(',', ''))
            data['ihsg_change_abs'] = float(ihsg_match.group(2).replace(',', ''))
            data['ihsg_change_pct'] = float(ihsg_match.group(3).replace(',', ''))

        # LQ45 & IDX30 from INDEX PERFORMANCE section in layout_text:
        # e.g. "LQ45   45   543.586   -2.36%   -35.79%"
        layout_perf_pos = layout_text.find('INDEX PERFORMANCE')
        if layout_perf_pos != -1:
            layout_perf_slice = layout_text[layout_perf_pos:layout_perf_pos + 1500]
            lq45_match = re.search(r'\bLQ45\s+45\s+([\d,]+\.\d+)\s+([+-]?\d+\.\d+)%', layout_perf_slice)
            if lq45_match:
                data['lq45_close'] = float(lq45_match.group(1).replace(',', ''))
                data['lq45_change_pct'] = float(lq45_match.group(2))
            idx30_match = re.search(r'\bIDX30\s+30\s+([\d,]+\.\d+)\s+([+-]?\d+\.\d+)%', layout_perf_slice)
            if idx30_match:
                data['idx30_close'] = float(idx30_match.group(1).replace(',', ''))
                data['idx30_change_pct'] = float(idx30_match.group(2))

            # Fallback if pdftotext -layout shifted label/value columns vertically (e.g. Windows poppler)
            if 'lq45_close' not in data or 'idx30_close' not in data:
                m_vals = re.search(
                    r'\b520\s+[\d,]+\.\d+.*?\b45\s+([\d,]+\.\d+).*?\b30\s+([\d,]+\.\d+)',
                    layout_perf_slice,
                    re.DOTALL
                )
                if m_vals:
                    data.setdefault('lq45_close', float(m_vals.group(1).replace(',', '')))
                    data.setdefault('idx30_close', float(m_vals.group(2).replace(',', '')))

            if 'lq45_change_pct' not in data or 'idx30_change_pct' not in data:
                row_pcts = []
                for line in layout_perf_slice.splitlines()[1:12]:
                    m = re.search(r'([+-]?\d+\.\d+)%', line[:60])
                    if m:
                        row_pcts.append(float(m.group(1)))
                if len(row_pcts) >= 3:
                    data.setdefault('lq45_change_pct', row_pcts[1])
                    data.setdefault('idx30_change_pct', row_pcts[2])

        # Final fallback from linear text if layout_text didn't match
        if 'lq45_close' not in data or 'idx30_close' not in data:
            idx_perf_pos = text.find('INDEX PERFORMANCE')
            if idx_perf_pos != -1:
                perf_text = text[idx_perf_pos:idx_perf_pos + 1500]
                featured_match = re.search(
                    r'\d+\s+[\d,]+\.\d+\s+45\s+([\d,]+\.\d+)\s+30\s+([\d,]+\.\d+)',
                    perf_text,
                    re.DOTALL
                )
                if featured_match:
                    data.setdefault('lq45_close', float(featured_match.group(1).replace(',', '')))
                    data.setdefault('idx30_close', float(featured_match.group(2).replace(',', '')))

        # USD/IDR BI rate from Page 1 (e.g. "~ USD/IDR BI = 18,387")
        usdidr_match = re.search(r'USD/IDR\s*BI\s*=\s*([\d,]+(?:\.\d+)?)', layout_text)
        if usdidr_match:
            data['usdidr_bi'] = float(usdidr_match.group(1).replace(',', ''))
            
        # 3. Value Traded & Market Cap
        value_match = re.search(r'([0-9]{1,3}(?:,[0-9]{3})+)\s+([0-9]{1,3}(?:,[0-9]{3})*|\d+)\s+.*?\(billion IDR\)', layout_text, re.DOTALL)
        if value_match:
            data['value_traded_bn_idr'] = float(value_match.group(1).replace(',', ''))
            
        market_cap_match = re.search(r'IHSG Market Cap\^.*?\n\s+([0-9]{1,3}(?:,[0-9]{3})*)', layout_text, re.DOTALL)
        if market_cap_match:
            data['total_market_cap_tn_idr'] = float(market_cap_match.group(1).replace(',', ''))

        # 4. Net Foreign
        foreign_match = re.search(r'NET FOREIGN.*?(-?[\d,]+\.\d+)\s+(-?[\d,]+\.\d+).*?Today\s+YTD', layout_text, re.DOTALL)
        if foreign_match:
            data['foreign_net_today'] = float(foreign_match.group(1).replace(',', ''))
                 
        # 5. Market Breadth (Advancers / Decliners)
        breadth_match = re.search(r'By Number\s+(\d+)\s+(\d+)\s+(\d+)\s+(\d+)\s+(\d+)', layout_text)
        if breadth_match:
            # Format in PDF: down >2%, down 0-2%, stable, up 0-2%, up >2%
            down_gt2 = int(breadth_match.group(1))
            down_0_2 = int(breadth_match.group(2))
            stable = int(breadth_match.group(3))
            up_0_2 = int(breadth_match.group(4))
            up_gt2 = int(breadth_match.group(5))
            
            data['decliners'] = down_gt2 + down_0_2
            data['stable'] = stable
            data['advancers'] = up_0_2 + up_gt2
            
            total_active = data['advancers'] + data['decliners']
            total = total_active + data['stable']
            
            # Approximated Breadth Score from PDF numbers
            if total_active > 0 and total > 0:
                ad_score = (data['advancers'] / total_active) * 100
                strong_movers = (up_gt2 / (up_gt2 + down_gt2)) * 100 if (up_gt2 + down_gt2) > 0 else 50
                active_participation = (total_active / total) * 100
                data['breadth_score'] = round(0.40 * ad_score + 0.30 * strong_movers + 0.30 * active_participation)
            
        # 6. Component Scores Table (Price Trend, Breadth, Flow, Sector, Volatility, Regime)
        # Table format: 14 Jul   50   61   22   90   67   55
        component_match = re.findall(r'(\d{1,2}\s+[A-Za-z]{3})\s+(\d+)\s+(\d+)\s+(\d+)\s+(\d+)\s+(\d+)\s+(\d+)', layout_text)
        if component_match:
            latest_row = component_match[-1]
            data['pt_score_pdf'] = int(latest_row[1])
            data['breadth_score_pdf'] = int(latest_row[2])
            data['flow_score_pdf'] = int(latest_row[3])
            data['sr_score_pdf'] = int(latest_row[4])
            data['vs_score_pdf'] = int(latest_row[5])
            data['regime_score_pdf'] = int(latest_row[6])

        # 7. Sector Indices
        sectors = ['Energy', 'Basic Materials', 'Industrials', 'Consumer Non-Cyclicals', 'Consumer Cyclicals', 'Healthcare', 'Financials', 'Properties & Real Estate', 'Technology', 'Infrastructures', 'Transportation & Logistic']
        data['sectors'] = {}
        for sector in sectors:
            sec_match = re.search(rf'\[[A-Z]\] {re.escape(sector)}\s+\d+\s+[\d,]+\.\d+\s+([+-]?\d+\.\d+)%\s+[+-]?\d+\.\d+%', text)
            if sec_match:
                data['sectors'][sector] = float(sec_match.group(1))

        return data

    except Exception as e:
        import traceback; traceback.print_exc(); return {"error": str(e)}

if __name__ == "__main__":
    if len(sys.argv) < 2:
        print(json.dumps({"error": "No PDF path provided"}))
        sys.exit(1)
        
    pdf_path = sys.argv[1]
    result = parse_idx_pdf(pdf_path)
    print(json.dumps(result))
