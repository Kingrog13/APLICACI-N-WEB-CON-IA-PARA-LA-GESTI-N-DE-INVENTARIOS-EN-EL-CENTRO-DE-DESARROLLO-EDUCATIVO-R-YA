"""
SIGIB-Rüya · Módulo de Inteligencia Artificial
Predicción de demanda y detección de anomalías sobre movimientos_inventario.
"""
import pandas as pd
import numpy as np
from sklearn.linear_model import LinearRegression
from sklearn.preprocessing import StandardScaler
import pymysql
from datetime import datetime, timedelta
from typing import Optional


# ── Conexión a la base de datos ───────────────────────────────────────────────
def conectar(host="127.0.0.1", port=3306, user="root", password="", db="ruya_db"):
    return pymysql.connect(
        host=host, port=port, user=user, password=password,
        database=db, cursorclass=pymysql.cursors.DictCursor
    )


def cargar_movimientos(conn) -> pd.DataFrame:
    sql = """
        SELECT
            m.id,
            m.insumo_id,
            i.nombre  AS insumo,
            i.unidad,
            m.tipo,
            m.cantidad,
            m.fecha
        FROM movimientos_inventario m
        JOIN insumos i ON i.id = m.insumo_id
        ORDER BY m.fecha
    """
    with conn.cursor() as cur:
        cur.execute(sql)
        rows = cur.fetchall()
    if not rows:
        return pd.DataFrame()
    df = pd.DataFrame(rows)
    df["fecha"] = pd.to_datetime(df["fecha"])
    df["cantidad"] = pd.to_numeric(df["cantidad"], errors="coerce")
    return df


def cargar_insumos(conn) -> pd.DataFrame:
    sql = "SELECT id, codigo, nombre, unidad, stock_actual, stock_minimo FROM insumos WHERE activo = 1"
    with conn.cursor() as cur:
        cur.execute(sql)
        rows = cur.fetchall()
    return pd.DataFrame(rows) if rows else pd.DataFrame()


# ── Predicción de demanda ─────────────────────────────────────────────────────
def predecir_demanda(df: pd.DataFrame, insumos: pd.DataFrame) -> list[dict]:
    """
    Para cada insumo con historial de salidas, predice la demanda del próximo mes
    usando regresión lineal sobre los totales mensuales.
    Con pocos datos usa el promedio simple como fallback.
    """
    if df.empty:
        return []

    salidas = df[df["tipo"] == "salida"].copy()
    if salidas.empty:
        return []

    salidas["mes"] = salidas["fecha"].dt.to_period("M")
    resultados = []

    for insumo_id, grupo in salidas.groupby("insumo_id"):
        mensual = grupo.groupby("mes")["cantidad"].sum().reset_index()
        mensual["mes_num"] = range(len(mensual))

        info = insumos[insumos["id"] == insumo_id]
        nombre  = info["nombre"].values[0]  if not info.empty else f"Insumo #{insumo_id}"
        unidad  = info["unidad"].values[0]  if not info.empty else ""
        stock   = float(info["stock_actual"].values[0]) if not info.empty else 0
        minimo  = float(info["stock_minimo"].values[0]) if not info.empty else 0

        if len(mensual) >= 3:
            X = mensual[["mes_num"]].values
            y = mensual["cantidad"].values
            modelo = LinearRegression().fit(X, y)
            pred = float(modelo.predict([[len(mensual)]])[0])
            metodo = "regresión lineal"
            confianza = min(95, 60 + len(mensual) * 5)
        else:
            pred = float(mensual["cantidad"].mean())
            metodo = "promedio"
            confianza = 50

        pred = max(0, round(pred, 2))
        deficit = round(pred - stock, 2) if pred > stock else 0

        resultados.append({
            "insumo_id":  int(insumo_id),
            "insumo":     nombre,
            "unidad":     unidad,
            "prediccion": pred,
            "stock_actual": round(stock, 2),
            "stock_minimo": round(minimo, 2),
            "deficit_proyectado": deficit,
            "alerta":     deficit > 0 or stock <= minimo,
            "metodo":     metodo,
            "confianza":  confianza,
            "meses_datos": int(len(mensual)),
        })

    resultados.sort(key=lambda x: x["deficit_proyectado"], reverse=True)
    return resultados


# ── Detección de anomalías ────────────────────────────────────────────────────
def detectar_anomalias(df: pd.DataFrame) -> list[dict]:
    """
    Detecta movimientos cuya cantidad se aleja 2 desviaciones estándar
    del promedio histórico del mismo insumo y tipo.
    Requiere al menos 5 registros por grupo para ser significativo.
    """
    if df.empty:
        return []

    anomalias = []
    for (insumo_id, tipo), grupo in df.groupby(["insumo_id", "tipo"]):
        if len(grupo) < 5:
            continue
        media = grupo["cantidad"].mean()
        std   = grupo["cantidad"].std()
        if std == 0:
            continue
        z = (grupo["cantidad"] - media) / std
        sospechosos = grupo[z.abs() > 2.0]
        for _, row in sospechosos.iterrows():
            anomalias.append({
                "id":        int(row["id"]),
                "insumo":    row["insumo"],
                "unidad":    row["unidad"],
                "tipo":      row["tipo"],
                "cantidad":  float(row["cantidad"]),
                "promedio":  round(float(media), 2),
                "desviacion": round(float(std), 2),
                "z_score":   round(float((row["cantidad"] - media) / std), 2),
                "fecha":     row["fecha"].strftime("%d/%m/%Y %H:%M"),
                "severidad": "alta" if abs((row["cantidad"] - media) / std) > 3 else "media",
            })

    anomalias.sort(key=lambda x: abs(x["z_score"]), reverse=True)
    return anomalias[:20]  # máximo 20 alertas


# ── Resumen del estado del inventario ────────────────────────────────────────
def resumen_inventario(conn) -> dict:
    with conn.cursor() as cur:
        cur.execute("SELECT COUNT(*) AS n FROM insumos WHERE activo = 1")
        total = cur.fetchone()["n"]

        cur.execute("SELECT COUNT(*) AS n FROM insumos WHERE activo = 1 AND stock_actual <= stock_minimo")
        bajo_minimo = cur.fetchone()["n"]

        cur.execute("""
            SELECT COUNT(*) AS n FROM movimientos_inventario
            WHERE fecha >= DATE_SUB(NOW(), INTERVAL 30 DAY)
        """)
        mov_30d = cur.fetchone()["n"]

    return {
        "total_insumos":    total,
        "bajo_minimo":      bajo_minimo,
        "movimientos_30d":  mov_30d,
        "fecha_analisis":   datetime.now().strftime("%d/%m/%Y %H:%M"),
    }
