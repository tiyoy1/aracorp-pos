from flask import Flask, jsonify, request, abort
from sqlalchemy import URL, create_engine, text
import pandas as pd
from functools import wraps
from dotenv import load_dotenv
from datetime import datetime, timedelta, timezone
import hmac
import os
import re

load_dotenv()

API_KEY = os.getenv("ANALYTICS_API_KEY")
if not API_KEY:
    raise RuntimeError("ANALYTICS_API_KEY is not set; refusing to start")

def require_api_key(f):
    @wraps(f)
    def decorated(*args, **kwargs):
        provided_key = request.headers.get('X-API-Key', '')
        if not hmac.compare_digest(provided_key, API_KEY):
            abort(401, description="Unauthorized: invalid or missing API key")
        return f(*args, **kwargs)
    return decorated

app = Flask(__name__)

# Same variable names as Laravel's .env (found by load_dotenv walking up from here);
# DB_USER / DB_NAME kept as fallbacks for older setups.
db_url = URL.create(
    'mysql+pymysql',
    username=os.getenv('DB_USERNAME', os.getenv('DB_USER', 'root')),
    password=os.getenv('DB_PASSWORD', ''),
    host=os.getenv('DB_HOST', '127.0.0.1'),
    port=int(os.getenv('DB_PORT', '3306')),
    database=os.getenv('DB_DATABASE', os.getenv('DB_NAME', 'aracorp-pos')),
)

# pre_ping: MySQL drops idle connections; long-running gunicorn workers would hit dead ones
engine = create_engine(db_url, pool_pre_ping=True)

# ── Shared building blocks ───────────────────────
# Timestamps are stored in UTC (Laravel app timezone). Reports bucket by the shop's
# local day/hour using this offset, e.g. +07:00 for WIB.
TZ_OFFSET = os.getenv('REPORT_TZ_OFFSET', '+00:00')
if not re.fullmatch(r'[+-]\d{2}:\d{2}', TZ_OFFSET):
    raise RuntimeError("REPORT_TZ_OFFSET must look like +07:00")
_sign = 1 if TZ_OFFSET[0] == '+' else -1
LOCAL_TZ = timezone(_sign * timedelta(hours=int(TZ_OFFSET[1:3]), minutes=int(TZ_OFFSET[4:6])))
LOCAL_TS = f"CONVERT_TZ(t.created_at, '+00:00', '{TZ_OFFSET}')"

# Sale lines net of returns and discount, EXCLUDING tax. Revenue = the line's share of what
# the customer paid (ti.subtotal * total/subtotal), minus refunds (stored as paid share), minus the tax part.
# Alias `tx` so outer queries can still join `transactions t`.
# ponytail: sale-date attribution; switch to refund-date if cash-drawer reconciliation needs it
NET_ITEMS = """
    SELECT ti.transaction_id, ti.product_id, ti.cost_price,
           ti.quantity - COALESCE(r.qty, 0) AS qty,
           CASE WHEN tx.subtotal > 0
                THEN (ti.subtotal * tx.total_price / tx.subtotal - COALESCE(r.refund, 0))
                     * (1 - COALESCE(tx.tax_amount / NULLIF(tx.total_price, 0), 0))
                ELSE ti.subtotal - COALESCE(r.refund, 0)
           END AS revenue
    FROM transaction_items ti
    JOIN transactions tx ON tx.id = ti.transaction_id
    LEFT JOIN (
        SELECT transaction_item_id, SUM(quantity) AS qty, SUM(refund_amount) AS refund
        FROM return_items GROUP BY transaction_item_id
    ) r ON r.transaction_item_id = ti.id
"""


def local_day_start_utc(days_back=0):
    """UTC timestamp of local midnight `days_back` days ago (index-friendly WHERE bound)."""
    local_midnight = datetime.now(LOCAL_TZ).replace(hour=0, minute=0, second=0, microsecond=0)
    start = local_midnight - timedelta(days=days_back)
    return start.astimezone(timezone.utc).replace(tzinfo=None)


def last_n_days(df, n, columns):
    """Reindex a per-day frame onto the last n local days, filling gaps with 0."""
    today = datetime.now(LOCAL_TZ).date()
    days = [today - timedelta(days=i) for i in range(n - 1, -1, -1)]
    df['date'] = pd.to_datetime(df['date']).dt.date
    df = df.set_index('date').reindex(days, fill_value=0).rename_axis('date').reset_index()
    for c in columns:
        df[c] = df[c].fillna(0).astype(float).round(2)
    df['date'] = df['date'].astype(str)
    return df


def requested_days(default=14):
    """?days= for trend charts, clamped to 1..90."""
    return max(1, min(90, request.args.get('days', default, type=int)))


def read(query, **params):
    return pd.read_sql(text(query), engine, params=params)


# ── 1. Sales summary (all time, net of refunds) ──
@app.route('/analytics/summary', methods=['GET'])
@require_api_key
def sales_summary():
    df = read(f"""
        SELECT COUNT(*) AS total_transactions, COALESCE(SUM(revenue), 0) AS total_revenue
        FROM (SELECT transaction_id, SUM(revenue) AS revenue FROM ({NET_ITEMS}) n GROUP BY transaction_id) x
    """)
    count = int(df['total_transactions'][0])
    revenue = float(df['total_revenue'][0])

    return jsonify({
        'total_revenue': round(revenue, 2),
        'total_transactions': count,
        'average_transaction': round(revenue / count, 2) if count else 0,
    })


# ── 2. Best sellers ──────────────────────────────
@app.route('/analytics/best-sellers', methods=['GET'])
@require_api_key
def best_sellers():
    df = read(f"""
        SELECT p.name, SUM(n.qty) AS total_sold, SUM(n.revenue) AS total_revenue
        FROM ({NET_ITEMS}) n
        JOIN products p ON p.id = n.product_id
        GROUP BY p.id, p.name
        HAVING SUM(n.qty) > 0
        ORDER BY total_sold DESC
        LIMIT 5
    """)
    if df.empty:
        return jsonify([])

    df['total_sold'] = df['total_sold'].astype(int)
    df['total_revenue'] = df['total_revenue'].astype(float).round(2)
    return jsonify(df.to_dict(orient='records'))


def _daily(days):
    df = read(f"""
        SELECT DATE({LOCAL_TS}) AS date,
               COUNT(DISTINCT t.id) AS total_transactions,
               SUM(n.revenue) AS revenue
        FROM ({NET_ITEMS}) n
        JOIN transactions t ON t.id = n.transaction_id
        WHERE t.created_at >= :start
        GROUP BY DATE({LOCAL_TS})
    """, start=local_day_start_utc(days - 1))
    df = last_n_days(df, days, ['revenue'])
    df['total_transactions'] = df['total_transactions'].astype(int)
    return df


# ── 3. Daily revenue (last 7 days, newest first) ─
@app.route('/analytics/daily-revenue', methods=['GET'])
@require_api_key
def daily_revenue():
    df = _daily(7).iloc[::-1]
    return jsonify(df[['date', 'total_transactions', 'revenue']].to_dict(orient='records'))


# ── 4. Low stock products ────────────────────────
@app.route('/analytics/low-stock', methods=['GET'])
@require_api_key
def low_stock():
    df = read('SELECT name, stock, price FROM products WHERE stock <= 10 ORDER BY stock ASC')
    if df.empty:
        return jsonify([])

    df['price'] = df['price'].astype(float).round(2)
    return jsonify(df.to_dict(orient='records'))


# ── 5. Today's summary ───────────────────────────
@app.route('/analytics/today', methods=['GET'])
@require_api_key
def today_summary():
    df = read(f"""
        SELECT COUNT(DISTINCT t.id) AS total_transactions, COALESCE(SUM(n.revenue), 0) AS revenue
        FROM ({NET_ITEMS}) n
        JOIN transactions t ON t.id = n.transaction_id
        WHERE t.created_at >= :start
    """, start=local_day_start_utc())

    return jsonify({
        'total_transactions': int(df['total_transactions'][0]),
        'revenue': round(float(df['revenue'][0]), 2),
    })


# ── 6. Revenue line chart (last ?days=, default 14) ─
@app.route('/analytics/revenue-chart', methods=['GET'])
@require_api_key
def revenue_chart():
    df = _daily(requested_days())
    return jsonify({'dates': df['date'].tolist(), 'values': df['revenue'].tolist()})


# ── 7. Category pie chart ────────────────────────
@app.route('/analytics/category-chart', methods=['GET'])
@require_api_key
def category_chart():
    df = read(f"""
        SELECT COALESCE(p.category, 'Uncategorized') AS category, SUM(n.revenue) AS revenue
        FROM ({NET_ITEMS}) n
        JOIN products p ON p.id = n.product_id
        GROUP BY COALESCE(p.category, 'Uncategorized')
        ORDER BY revenue DESC
    """)
    if df.empty:
        return jsonify({'labels': [], 'values': []})

    return jsonify({
        'labels': df['category'].tolist(),
        'values': df['revenue'].astype(float).round(2).tolist(),
    })


# ── 8. Hourly sales bar chart (all time, local hour) ─
@app.route('/analytics/hourly-chart', methods=['GET'])
@require_api_key
def hourly_chart():
    df = read(f"""
        SELECT HOUR({LOCAL_TS}) AS hour, COUNT(DISTINCT t.id) AS transactions, SUM(n.revenue) AS revenue
        FROM ({NET_ITEMS}) n
        JOIN transactions t ON t.id = n.transaction_id
        GROUP BY HOUR({LOCAL_TS})
    """)
    if df.empty:
        return jsonify({'hours': [], 'transactions': [], 'revenue': []})

    df = pd.DataFrame({'hour': range(24)}).merge(df, on='hour', how='left').fillna(0)

    return jsonify({
        'hours': [f"{int(h):02d}:00" for h in df['hour'].tolist()],
        'transactions': df['transactions'].astype(int).tolist(),
        'revenue': df['revenue'].astype(float).round(2).tolist(),
    })


def _profit(where='', **params):
    df = read(f"""
        SELECT COALESCE(SUM(n.revenue), 0) AS revenue, COALESCE(SUM(n.qty * n.cost_price), 0) AS cogs
        FROM ({NET_ITEMS}) n
        JOIN transactions t ON t.id = n.transaction_id
        {where}
    """, **params)
    revenue = float(df['revenue'][0])
    cogs = float(df['cogs'][0])
    gross_profit = revenue - cogs
    margin = (gross_profit / revenue * 100) if revenue > 0 else 0
    return revenue, cogs, gross_profit, margin


# ── 9. Profit summary (all time) ─────────────────
@app.route('/analytics/profit-summary', methods=['GET'])
@require_api_key
def profit_summary():
    revenue, cogs, gross_profit, margin = _profit()
    return jsonify({
        'revenue': round(revenue, 2),
        'cogs': round(cogs, 2),
        'gross_profit': round(gross_profit, 2),
        'margin_percent': round(margin, 1),
    })


# ── 10. Today's profit ───────────────────────────
@app.route('/analytics/profit-today', methods=['GET'])
@require_api_key
def profit_today():
    _, _, gross_profit, margin = _profit('WHERE t.created_at >= :start', start=local_day_start_utc())
    return jsonify({'gross_profit': round(gross_profit, 2), 'margin_percent': round(margin, 1)})


# ── 11. Profit trend (last ?days=, default 14) ───
@app.route('/analytics/profit-trend', methods=['GET'])
@require_api_key
def profit_trend():
    days = requested_days()
    df = read(f"""
        SELECT DATE({LOCAL_TS}) AS date, SUM(n.revenue) AS revenue, SUM(n.qty * n.cost_price) AS cogs
        FROM ({NET_ITEMS}) n
        JOIN transactions t ON t.id = n.transaction_id
        WHERE t.created_at >= :start
        GROUP BY DATE({LOCAL_TS})
    """, start=local_day_start_utc(days - 1))
    df = last_n_days(df, days, ['revenue', 'cogs'])
    df['profit'] = (df['revenue'] - df['cogs']).round(2)

    return jsonify({
        'dates': df['date'].tolist(),
        'profit': df['profit'].tolist(),
        'revenue': df['revenue'].tolist(),
    })


# ── 12. Profit by product (top 5 by revenue) ─────
@app.route('/analytics/profit-by-product', methods=['GET'])
@require_api_key
def profit_by_product():
    df = read(f"""
        SELECT p.name, SUM(n.revenue) AS revenue, SUM(n.qty * n.cost_price) AS cogs
        FROM ({NET_ITEMS}) n
        JOIN products p ON p.id = n.product_id
        GROUP BY p.id, p.name
        ORDER BY revenue DESC
        LIMIT 5
    """)
    if df.empty:
        return jsonify([])

    df['revenue'] = df['revenue'].fillna(0).astype(float).round(2)
    df['cogs'] = df['cogs'].fillna(0).astype(float).round(2)
    df['gross_profit'] = (df['revenue'] - df['cogs']).round(2)
    df['margin_percent'] = [
        round(g / r * 100, 1) if r > 0 else 0 for g, r in zip(df['gross_profit'], df['revenue'])
    ]

    return jsonify(df.to_dict(orient='records'))


if __name__ == '__main__':
    # Dev only. Production: gunicorn -w 2 -b 0.0.0.0:5001 analytics:app
    app.run(port=5001, debug=os.getenv('FLASK_DEBUG') == '1')
