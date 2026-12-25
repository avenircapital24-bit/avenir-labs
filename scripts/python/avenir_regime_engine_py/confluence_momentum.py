def hitung_momentum(ret_abs, bm_latest=None, bm_10_ago=None):
    """Momentum sektor 10 sesi terhadap IHSG.

    Tanpa penutupan IHSG di salah satu ujung, return relatif None dan sinyal netral:
    IHSG yang belum tersedia tidak boleh dianggap 0%.
    """
    if not bm_latest or not bm_10_ago or bm_latest <= 0 or bm_10_ago <= 0:
        return {'abs_': float(ret_abs), 'rel': None, 'sig': 0}
    rel = float(ret_abs - (bm_latest - bm_10_ago) / bm_10_ago * 100.0)
    return {'abs_': float(ret_abs), 'rel': rel, 'sig': 1 if rel > 1.5 else (-1 if rel < -1.5 else 0)}
