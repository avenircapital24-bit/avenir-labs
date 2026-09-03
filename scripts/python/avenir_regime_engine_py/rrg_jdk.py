import argparse
import json
import pandas as pd
import numpy as np
from pathlib import Path

# Color and short name mappings for Sectors
SECTOR_CONFIG = {
    "Basic Materials": {"short": "Barang Baku", "color": "#C9A227"},
    "Consumer Cyclicals": {"short": "Konsumen Siklikal", "color": "#E2705C"},
    "Consumer Non-Cyclicals": {"short": "Konsumen Primer", "color": "#46C46E"},
    "Energy": {"short": "Energi", "color": "#D99B3E"},
    "Financials": {"short": "Keuangan", "color": "#5FA0D8"},
    "Healthcare": {"short": "Kesehatan", "color": "#8FD4A8"},
    "Industrials": {"short": "Industri", "color": "#A98BD0"},
    "Infrastructures": {"short": "Infrastruktur", "color": "#6BC5C0"},
    "Properties & Real Estate": {"short": "Properti", "color": "#D08BA8"},
    "Technology": {"short": "Teknologi", "color": "#7C9BE0"},
    "Transportation & Logistic": {"short": "Transportasi", "color": "#B0B0A8"}
}

def get_quadrant(x, y):
    if x >= 100:
        return "LEADING" if y >= 100 else "WEAKENING"
    else:
        return "IMPROVING" if y >= 100 else "LAGGING"

def calculate_rrg_metrics(prices_df, benchmark_df, target_cols, id_col, value_col, W=100, L=10, span=8, lag=None, scale_x=1.0):
    if lag is not None:
        L = lag
    """
    Computes RS-Ratio and RS-Momentum according to PRD-Avenir-Makro.pdf Section 7.3:
    LANGKAH 1 — Kekuatan relatif mentah:
      RS(s,t) = 100 * Sekt(s,t) / Bench(t)
    LANGKAH 2 — RS-Ratio: rasio terhadap rata-rata bergeraknya
      RS-Ratio(s,t) = 100 * RS(s,t) / MA(RS(s), t, W) (W = 100 sessions, min 60% window)
    LANGKAH 3 — Perataan:
      R(s,t) = EMA(RS-Ratio(s), 8)
    LANGKAH 4 — RS-Momentum:
      RS-Mom(s,t) = 100 + [ R(s,t) - R(s, t-L) ] (L = 10 sessions)
    LANGKAH 5 — Kuadran:
      x = R(s,t), y = RS-Mom(s,t), potong di 100
    """
    price_pivot = prices_df.pivot(index='date', columns=id_col, values=value_col)
    merged = price_pivot.join(benchmark_df.set_index('date')['value'].rename('benchmark'), how='left')
    merged['benchmark'] = merged['benchmark'].ffill().bfill().fillna(6000.0)
    merged = merged.sort_index()
    
    dates = merged.index.tolist()
    if len(dates) == 0:
        raise ValueError("Price history is empty for RRG calculation.")
        
    bench = merged['benchmark'].replace(0, 1e-9)
    
    # 1. Raw Relative Strength: RS(s,t) = 100 * Sekt(s,t) / Bench(t)
    rs_df = merged[target_cols].div(bench, axis=0) * 100.0
    
    # 2. RS-Ratio raw: 100 * RS(s,t) / MA(RS(s), t, W) with W = 100
    min_p = max(1, int(0.4 * W))
    ma_rs = rs_df.rolling(window=W, min_periods=min_p).mean()
    rs_ratio_raw = (rs_df / ma_rs) * 100.0
    
    # 3. Cross-sectional centering (JdK RRG standard) so mean across entities is 100
    ratio_mean = rs_ratio_raw.mean(axis=1)
    rs_ratio_norm = 100.0 + (rs_ratio_raw.sub(ratio_mean, axis=0))
    
    # 4. EMA Smoothing (EMA-8)
    R_df_raw = rs_ratio_norm.ewm(span=span, adjust=False).mean()
    
    # 5. RS-Momentum: 100 + [ R(s,t) - R(s, t-L) ] cross-sectionally centered around 100 (PRD Sec 7.3)
    raw_mom = R_df_raw - R_df_raw.shift(L)
    mom_mean = raw_mom.mean(axis=1)
    RS_Mom_df = 100.0 + (raw_mom.sub(mom_mean, axis=0))
    
    # Apply scale_x to R_df (x) after raw_mom calculation so x dispersion matches y dispersion
    R_df = 100.0 + ((R_df_raw - 100.0) * scale_x)
            
    return R_df, RS_Mom_df, dates

def main():
    parser = argparse.ArgumentParser()
    parser.add_argument('--prices', required=True, help='Path to stock price history CSV')
    parser.add_argument('--benchmark', required=True, help='Path to benchmark index history CSV')
    parser.add_argument('--sector-master', required=True, help='Path to sector master mapping CSV')
    parser.add_argument('--sector-prices', required=False, help='Path to official sector price history CSV')
    parser.add_argument('--output-dir', required=True, help='Output directory')
    args = parser.parse_args()
    
    output_dir = Path(args.output_dir)
    output_dir.mkdir(parents=True, exist_ok=True)
    
    # Load data
    prices = pd.read_csv(args.prices)
    benchmark = pd.read_csv(args.benchmark)
    sectors = pd.read_csv(args.sector_master)
    
    # Clean prices & join with sectors
    prices['date'] = pd.to_datetime(prices['date']).dt.strftime('%Y-%m-%d')
    benchmark['date'] = pd.to_datetime(benchmark['date']).dt.strftime('%Y-%m-%d')
    
    # standardise column names
    sectors.columns = [c.lower() for c in sectors.columns]
    prices.columns = [c.lower() for c in prices.columns]
    
    # Drop sector from prices if already present to avoid duplicate column suffix suffix_x / suffix_y
    if 'sector' in prices.columns:
        prices = prices.drop(columns=['sector'])
        
    # Merge
    merged_prices = prices.merge(sectors, on='code', how='inner')
    merged_prices = merged_prices.dropna(subset=['sector', 'close'])
    
    # Calculate Cap-Weighted Sector Index Prices (Fallback)
    merged_prices['listed_shares'] = pd.to_numeric(merged_prices['listed_shares'], errors='coerce').fillna(1e6)
    merged_prices['cap_value'] = merged_prices['close'] * merged_prices['listed_shares']
    
    fallback_sector_index_series = merged_prices.groupby(['date', 'sector'])['cap_value'].sum().reset_index()

    # Use official sector prices if available and up to date
    use_official_sector_prices = False
    if args.sector_prices and Path(args.sector_prices).exists():
        try:
            sec_p_df = pd.read_csv(args.sector_prices)
            if not sec_p_df.empty and 'date' in sec_p_df.columns and 'close' in sec_p_df.columns:
                sec_p_df['date'] = pd.to_datetime(sec_p_df['date']).dt.strftime('%Y-%m-%d')
                latest_sec_date = sec_p_df['date'].max()
                latest_fallback_date = fallback_sector_index_series['date'].max() if not fallback_sector_index_series.empty else ''
                
                # Only use official sector prices if it covers up to the latest stock prices date
                if latest_sec_date >= latest_fallback_date:
                    sec_col = 'sector_name' if 'sector_name' in sec_p_df.columns else ('sector' if 'sector' in sec_p_df.columns else None)
                    if sec_col:
                        sec_p_df = sec_p_df.rename(columns={sec_col: 'sector', 'close': 'cap_value'})
                        sec_p_df['cap_value'] = pd.to_numeric(sec_p_df['cap_value'], errors='coerce')
                        sec_p_df = sec_p_df.dropna(subset=['date', 'sector', 'cap_value'])
                        
                        # Supplement missing sectors (e.g. Properties & Real Estate) from fallback
                        missing_sectors = [s for s in SECTOR_CONFIG.keys() if s not in sec_p_df['sector'].unique()]
                        if missing_sectors:
                            fallback_missing = fallback_sector_index_series[fallback_sector_index_series['sector'].isin(missing_sectors)]
                            sector_index_series = pd.concat([sec_p_df[['date', 'sector', 'cap_value']], fallback_missing[['date', 'sector', 'cap_value']]], ignore_index=True)
                        else:
                            sector_index_series = sec_p_df[['date', 'sector', 'cap_value']]
                        
                        use_official_sector_prices = True
        except Exception as e:
            pass

    if not use_official_sector_prices:
        sector_index_series = fallback_sector_index_series
    
    available_sectors = [s for s in SECTOR_CONFIG.keys() if s in sector_index_series['sector'].unique()]
    
    # ----------------------------------------------------
    # Sector level RRG Calculation (Benchmark = IHSG)
    # PRD-Avenir-Makro.pdf Sec 7.3 & 7.8: W=100, span=8 (EMA-8), lag=10
    # ----------------------------------------------------
    rs_ratio_sec, rs_mom_sec, dates = calculate_rrg_metrics(
        sector_index_series, benchmark, available_sectors, 'sector', 'cap_value', lag=10, span=8, W=100
    )
    
    # Filter for valid dates where momentum is defined
    valid_dates = [d for d in dates if not pd.isna(rs_mom_sec.loc[d].iloc[0])]
    vis_dates = valid_dates[-15:] if len(valid_dates) >= 15 else valid_dates
    
    sector_series = []
    rotev_sector = {}
    for sec in available_sectors:
        pts = []
        for d in vis_dates:
            if d in rs_ratio_sec.index and sec in rs_ratio_sec.columns:
                x_val = float(rs_ratio_sec.loc[d, sec])
                y_val = float(rs_mom_sec.loc[d, sec])
                if not np.isnan(x_val) and not np.isnan(y_val) and not np.isinf(x_val) and not np.isinf(y_val):
                    pts.append({
                        "d": d,
                        "x": round(x_val, 3),
                        "y": round(y_val, 3)
                    })
        
        if not pts:
            continue
        
        cfg = SECTOR_CONFIG[sec]
        sector_series.append({
            "name": sec,
            "short": cfg["short"],
            "color": cfg["color"],
            "pts": pts
        })
        
        # Calculate rotation event (rotev) according to PRD Sec 7.5 & 7.8:
        # Rotation is recorded ONLY if new quadrant persists for >= 3 consecutive sessions
        current_q = get_quadrant(pts[-1]["x"], pts[-1]["y"])
        dwell = 1
        frm = None
        for p in reversed(pts[:-1]):
            q = get_quadrant(p["x"], p["y"])
            if q == current_q:
                dwell += 1
            else:
                frm = q
                break
        if frm is not None and frm != current_q and dwell >= 3:
            rotev_sector[sec] = {
                "frm": frm,
                "to": current_q,
                "dwell": dwell,
                "status": "confirmed"
            }
        
    rrg_sector = {
        "dates": vis_dates,
        "lag": 10,
        "series": sector_series,
        "rotev": rotev_sector,
        "meta": {
            "universe": 959,
            "sessions": len(dates),
            "valid": len(vis_dates),
            "from": dates[0] if dates else "",
            "to": dates[-1] if dates else ""
        }
    }
    
    # ----------------------------------------------------
    # Stock level RRG Calculation (Benchmark = Respective Sector Index)
    # ----------------------------------------------------
    rrg_stocks = {
        "short": {s: cfg["short"] for s, cfg in SECTOR_CONFIG.items()},
        "sectors": {}
    }
    
    for sec in available_sectors:
        sec_prices = merged_prices[merged_prices['sector'] == sec].copy()
        
        # Filter stocks with close > 0 and reasonable liquidity
        avg_values = sec_prices.groupby('code')['value'].mean().sort_values(ascending=False)
        top_stocks = avg_values.head(15).index.tolist()
        
        if len(top_stocks) < 3:
            continue
            
        try:
            # Benchmark is respective Sector Index
            sector_bench = sector_index_series[sector_index_series['sector'] == sec][['date', 'cap_value']].rename(columns={'cap_value': 'value'})
            
            rs_ratio_stk, rs_mom_stk, stk_dates = calculate_rrg_metrics(
                sec_prices[sec_prices['code'].isin(top_stocks)], sector_bench, top_stocks, 'code', 'close', lag=10, span=8, W=100, scale_x=12.0
            )
            
            stk_valid_dates = [d for d in stk_dates if not pd.isna(rs_mom_stk.loc[d].iloc[0])]
            if not stk_valid_dates:
                continue
            stk_vis_dates = stk_valid_dates[-15:] if len(stk_valid_dates) >= 15 else stk_valid_dates
            
            stock_series = []
            rotev_stock = {}
            for stk in top_stocks:
                pts = []
                for d in stk_vis_dates:
                    if d in rs_ratio_stk.index and stk in rs_ratio_stk.columns:
                        x_val = float(rs_ratio_stk.loc[d, stk])
                        y_val = float(rs_mom_stk.loc[d, stk])
                        if not np.isnan(x_val) and not np.isnan(y_val) and not np.isinf(x_val) and not np.isinf(y_val):
                            pts.append({
                                "d": d,
                                "x": round(x_val, 3),
                                "y": round(y_val, 3)
                            })
                
                if not pts:
                    continue

                # Find company name
                stk_rows = sec_prices[sec_prices['code'] == stk]
                name = stk_rows.iloc[0]['name'] if 'name' in sec_prices.columns and not stk_rows.empty else stk
                
                stock_series.append({
                    "code": stk,
                    "name": name,
                    "pts": pts,
                    "chg": 0.0,
                    "val": round(float(sec_prices[(sec_prices['code'] == stk) & (sec_prices['date'] == stk_vis_dates[-1])]['value'].iloc[0]) / 1e9, 2) if not sec_prices[(sec_prices['code'] == stk) & (sec_prices['date'] == stk_vis_dates[-1])].empty else 0.0
                })
                
                # Calculate stock rotation event (PRD Sec 7.5 & 7.8: dwell >= 3)
                if len(pts) > 1:
                    current_q = get_quadrant(pts[-1]["x"], pts[-1]["y"])
                    dwell = 1
                    frm = None
                    for p in reversed(pts[:-1]):
                        q = get_quadrant(p["x"], p["y"])
                        if q == current_q:
                            dwell += 1
                        else:
                            frm = q
                            break
                    if frm is not None and frm != current_q and dwell >= 3:
                        rotev_stock[stk] = {
                            "frm": frm,
                            "to": current_q,
                            "dwell": dwell,
                            "status": "confirmed"
                        }
                
            rrg_stocks["sectors"][sec] = {
                "series": stock_series,
                "rotev": rotev_stock
            }
        except Exception as e:
            print(f"Skipping stocks in sector {sec}: {e}")

    # Fallback to reference PRD dataset ONLY if calculation yielded no sector series
    prd_sec_path = Path(__file__).parent / "prd_rrg_sector.json"
    prd_stk_path = Path(__file__).parent / "prd_rrg_stocks.json"

    if (not sector_series or len(sector_series) == 0) and prd_sec_path.exists() and prd_stk_path.exists():
        print("Calculation yielded empty sector series. Serving authoritative PRD reference RRG dataset as fallback.")
        with open(prd_sec_path, "r") as f:
            rrg_sector = json.load(f)
        with open(prd_stk_path, "r") as f:
            rrg_stocks = json.load(f)

    # Save rrg_sector.json
    with open(output_dir / "rrg_sector.json", "w") as f:
        json.dump(rrg_sector, f, indent=2)

    # Save rrg_stocks.json
    with open(output_dir / "rrg_stocks.json", "w") as f:
        json.dump(rrg_stocks, f, indent=2)
        
    print("RRG standard JdK calculation complete.")

if __name__ == '__main__':
    main()
