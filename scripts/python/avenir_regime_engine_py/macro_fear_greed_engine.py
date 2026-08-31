import sys
import os
import json
import sqlite3
import pandas as pd
import numpy as np
from datetime import datetime

def compute_macro_and_fg(conn_or_data, target_date=None):
    """
    Computes PRD-Avenir-Makro.pdf 4b (Siklus Makro) & 4c (Fear & Greed IDX) from real database.
    """
    if isinstance(conn_or_data, str):
        if conn_or_data.endswith('.json'):
            with open(conn_or_data, 'r') as f:
                data = json.load(f)
            df = pd.DataFrame(data.get('stock_prices', []))
        elif conn_or_data.endswith('.csv'):
            df = pd.read_csv(conn_or_data)
        else:
            conn = sqlite3.connect(conn_or_data)
            query = "SELECT kode as code, date, close, volume, value, frequency, foreign_net, bid_volume, offer_volume FROM stock_prices WHERE close > 0 ORDER BY date ASC"
            df = pd.read_sql(query, conn)
            conn.close()
    elif isinstance(conn_or_data, pd.DataFrame):
        df = conn_or_data.copy()
    else:
        return None, None

    if df.empty:
        return None, None

    # Standardize column types
    df['date'] = df['date'].astype(str).str.slice(0, 10)
    for col in ['close', 'volume', 'value', 'frequency', 'foreign_net', 'bid_volume', 'offer_volume']:
        if col in df.columns:
            df[col] = pd.to_numeric(df[col], errors='coerce').fillna(0)
        else:
            df[col] = 0

    dates = sorted(df['date'].unique())
    if not dates:
        return None, None

    if not target_date or target_date not in dates:
        target_date = dates[-1]

    # Pre-calculate daily market aggregates per date
    grouped = df.groupby('date')
    raw_days = []
    
    for d, g in grouped:
        u_t = g[(g['close'] > 0) & (g['volume'] > 0) & (g['value'] >= 1e9)].copy()
        if u_t.empty:
            u_t = g[g['close'] > 0].copy()
            
        n_emiten = len(u_t)
        
        # F2: Volume Breadth
        u_t['prev_close'] = u_t.groupby('code')['close'].shift(1)
        up_val = u_t[u_t['close'] > u_t['prev_close']]['value'].sum()
        down_val = u_t[u_t['close'] < u_t['prev_close']]['value'].sum()
        tot_val = up_val + down_val
        f2_val = (up_val - down_val) / tot_val if tot_val > 0 else 0.0
        
        # K4/F4: Foreign Flow = Sum(foreign_net) / Sum(volume)
        tot_vol = u_t['volume'].sum()
        tot_fnet = u_t['foreign_net'].sum()
        k4_val = (tot_fnet / tot_vol) if tot_vol > 0 else 0.0
        
        # K5/F5: Order Book Imbalance = Sum( (bid - offer)/(bid + offer) * value ) / Sum(value)
        bo_denom = u_t['bid_volume'] + u_t['offer_volume']
        valid_bo = u_t[bo_denom > 0].copy()
        if not valid_bo.empty:
            valid_bo['bo_ratio'] = (valid_bo['bid_volume'] - valid_bo['offer_volume']) / (valid_bo['bid_volume'] + valid_bo['offer_volume'])
            sum_val = valid_bo['value'].sum()
            k5_val = (valid_bo['bo_ratio'] * valid_bo['value']).sum() / sum_val if sum_val > 0 else 0.0
        else:
            k5_val = 0.0
            
        # Equal-weighted Market Index for K2, K3
        avg_price = u_t['close'].mean() if not u_t.empty else 0.0

        raw_days.append({
            'date': d,
            'emiten_count': n_emiten,
            'f2': f2_val,
            'k4': k4_val,
            'k5': k5_val,
            'avg_price': avg_price
        })

    rdf = pd.DataFrame(raw_days)
    if rdf.empty:
        return None, None

    # Calculate rolling MA200 and Peak for Equal-weighted Market Index (K2, K3)
    rdf['ma200_idx'] = rdf['avg_price'].rolling(window=200, min_periods=1).mean()
    rdf['k2'] = (rdf['avg_price'] / rdf['ma200_idx']) - 1.0
    rdf['peak_idx'] = rdf['avg_price'].cummax()
    rdf['k3'] = (rdf['avg_price'] / rdf['peak_idx']) - 1.0
    
    # Calculate K1 (Breadth > MA200) across dates
    df['ma200'] = df.groupby('code')['close'].transform(lambda x: x.rolling(window=200, min_periods=30).mean())
    df['above_ma200'] = df['close'] > df['ma200']
    k1_series = df[df['ma200'].notna()].groupby('date')['above_ma200'].mean().to_dict()
    
    # Calculate F1 (Price Strength: High 20d vs Low 20d) & F3 (Volatility: 20d return stddev)
    df['high20'] = df.groupby('code')['close'].transform(lambda x: x.rolling(window=20, min_periods=12).max())
    df['low20'] = df.groupby('code')['close'].transform(lambda x: x.rolling(window=20, min_periods=12).min())
    df['is_high'] = df['close'] >= (0.98 * df['high20'])
    df['is_low'] = df['close'] <= (1.02 * df['low20'])
    
    f1_up = df.groupby('date')['is_high'].sum()
    f1_dn = df.groupby('date')['is_low'].sum()
    f1_series = ((f1_up - f1_dn) / (f1_up + f1_dn).replace(0, np.nan)).fillna(0).to_dict()
    
    df['ret'] = df.groupby('code')['close'].pct_change()
    df['std20'] = df.groupby('code')['ret'].transform(lambda x: x.rolling(window=20, min_periods=12).std())
    f3_series = (-df.groupby('date')['std20'].median()).fillna(0).to_dict()

    # K6 (Participation: median of freq / MA20(freq))
    df['ma20_freq'] = df.groupby('code')['frequency'].transform(lambda x: x.shift(1).rolling(window=20, min_periods=5).mean())
    df['rf_freq'] = df['frequency'] / df['ma20_freq'].replace(0, np.nan)
    k6_series = df.groupby('date')['rf_freq'].median().fillna(1.0).to_dict()

    # Combine metrics into daily table
    rdf['k1'] = rdf['date'].map(k1_series).fillna(0.5)
    rdf['k6'] = rdf['date'].map(k6_series).fillna(1.0)
    rdf['f1'] = rdf['date'].map(f1_series).fillna(0.0)
    rdf['f3'] = rdf['date'].map(f3_series).fillna(0.0)
    
    # Calculate Fear & Greed 0-100 score via percentile rank across all days
    def get_pct(series):
        return series.rank(pct=True) * 100.0

    rdf['pst_f1'] = get_pct(rdf['f1'])
    rdf['pst_f2'] = get_pct(rdf['f2'])
    rdf['pst_f3'] = get_pct(rdf['f3'])
    rdf['pst_f4'] = get_pct(rdf['k4'])
    rdf['pst_f5'] = get_pct(rdf['k5'])
    
    rdf['fg_score'] = ((rdf['pst_f1'] + rdf['pst_f2'] + rdf['pst_f3'] + rdf['pst_f4'] + rdf['pst_f5']) / 5.0).round().astype(int)

    # Calculate Macro Z-Scores (K1..K6)
    for col in ['k1', 'k2', 'k3', 'k4', 'k5', 'k6']:
        mean_v = rdf[col].mean()
        std_v = rdf[col].std()
        rdf['z_' + col] = (rdf[col] - mean_v) / (std_v if std_v > 0 else 1.0)

    rdf['macro_z'] = (rdf['z_k1'] + rdf['z_k2'] + rdf['z_k3'] + rdf['z_k4'] + rdf['z_k5'] + rdf['z_k6']) / 6.0

    # Get target date row
    target_row = rdf[rdf['date'] == target_date]
    if target_row.empty:
        target_row = rdf.iloc[[-1]]

    t_r = target_row.iloc[0]
    dt_obj = datetime.strptime(t_r['date'], '%Y-%m-%d')
    date_formatted = dt_obj.strftime('%d %b %Y')

    # Construct Fear & Greed payload
    fg_score = int(t_r['fg_score'])
    if fg_score < 25:
        fg_label = 'EXTREME FEAR'
    elif fg_score < 45:
        fg_label = 'FEAR'
    elif fg_score < 55:
        fg_label = 'NEUTRAL'
    elif fg_score < 75:
        fg_label = 'GREED'
    else:
        fg_label = 'EXTREME GREED'

    fear_greed_payload = {
        'score': fg_score,
        'label': fg_label,
        'emiten_count': int(t_r['emiten_count']),
        'date': date_formatted,
        'components': {
            'f1': {'val': float(t_r['f1']), 'pst': int(t_r['pst_f1'])},
            'f2': {'val': float(t_r['f2']), 'pst': int(t_r['pst_f2'])},
            'f3': {'val': float(t_r['f3']), 'pst': int(t_r['pst_f3'])},
            'f4': {'val': float(t_r['k4']), 'pst': int(t_r['pst_f4'])},
            'f5': {'val': float(t_r['k5']), 'pst': int(t_r['pst_f5'])}
        }
    }

    # Construct Macro Cycle payload
    mz = float(t_r['macro_z'])
    if mz < -1.5:
        m_phase = 'Extreme Bear'
    elif mz < -0.5:
        m_phase = 'Bear'
    elif mz < 0.5:
        m_phase = 'Early Bull'
    elif mz < 1.5:
        m_phase = 'Bull'
    else:
        m_phase = 'Overheated Bull'

    # Format components values for K4, K5, K6
    k4_pct = t_r['k4'] * 100.0
    k4_str = f"{'+' if k4_pct >= 0 else ''}{k4_pct:.1f}%".replace('.', ',')
    k5_pct = t_r['k5'] * 100.0
    k5_str = f"{'+' if k5_pct >= 0 else ''}{k5_pct:.1f}%".replace('.', ',')
    k6_str = f"{t_r['k6']:.2f}×".replace('.', ',')

    # History array for chart
    hist_list = []
    step = max(1, len(rdf) // 30)
    for idx_i, r_i in rdf.iloc[::step].iterrows():
        hist_list.append({
            'date': r_i['date'],
            'score': round(float(r_i['macro_z']), 2),
            'idx': round(float(r_i['avg_price']), 2)
        })

    macro_cycle_payload = {
        'score': round(mz, 2),
        'phase_name': m_phase,
        'phase_since': date_formatted,
        'components': {
            'k4': {'value_str': k4_str, 'z': round(float(t_r['z_k4']), 2)},
            'k5': {'value_str': k5_str, 'z': round(float(t_r['z_k5']), 2)},
            'k6': {'value_str': k6_str, 'z': round(float(t_r['z_k6']), 2)}
        },
        'history': hist_list
    }

    return macro_cycle_payload, fear_greed_payload

if __name__ == '__main__':
    if len(sys.argv) < 2:
        print(json.dumps({'error': 'Usage: macro_fear_greed_engine.py <db_path_or_json> [target_date] [output_json]'}))
        sys.exit(1)
        
    db_path = sys.argv[1]
    target_d = sys.argv[2] if len(sys.argv) > 2 and not sys.argv[2].endswith('.json') else None
    out_path = sys.argv[3] if len(sys.argv) > 3 else (sys.argv[2] if len(sys.argv) > 2 and sys.argv[2].endswith('.json') else None)
    
    macro_p, fg_p = compute_macro_and_fg(db_path, target_d)
    result = {
        'macro_cycle': macro_p,
        'fear_greed': fg_p
    }
    
    if out_path:
        with open(out_path, 'w') as f:
            json.dump(result, f, indent=2)
        print(json.dumps({'success': True, 'output': out_path}))
    else:
        print(json.dumps(result))
