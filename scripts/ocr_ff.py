#!/usr/bin/env python3
"""ocr_ff.py — извлекает колонку Free-float (FFi) из GIF таблицы состава индекса MOEX.

Служебный скрипт: вызывается из scripts/freefloat.php.
Таблица состава информера MOEX имеет фиксированную раскладку (8 колонок, ширина 1035 px):
№ | Код | Цена | Эффективное кол-во | Капитализация | Free-float (FFi) | Wi | Кап. в индексе | Вес.
Колонка FFi — x ≈ 595–700. Обрезка ×3, tesseract --psm 6, десятичная запятая.

  python3 ocr_ff.py FILE.gif
stdout — JSON {"ok": bool, "ff": [float...], "width": int, "height": int, "error"?: str}.
Код выхода 0/1. Требуется: PIL (Pillow), tesseract.
"""
import sys, json, re, subprocess, tempfile, os

def emit(obj, code):
    print(json.dumps(obj, ensure_ascii=False))
    sys.exit(code)

if len(sys.argv) < 2:
    emit({"ok": False, "ff": [], "error": "usage: ocr_ff.py FILE.gif"}, 2)
path = sys.argv[1]
try:
    from PIL import Image
except Exception:
    emit({"ok": False, "ff": [], "error": "Pillow not installed (pip install Pillow)"}, 1)
try:
    im = Image.open(path).convert("RGB")
except Exception as e:
    emit({"ok": False, "ff": [], "error": f"cannot open image: {e}"}, 1)
w, h = im.size
# Колонка FFi для стандартной раскладки 1035 px. Для другой ширины — пропорционально.
x0 = int(round(595 / 1035 * w)); x1 = int(round(700 / 1035 * w))
crop = im.crop((x0, 40, x1, h))
crop = crop.resize((crop.width * 3, crop.height * 3))
tmp = tempfile.NamedTemporaryFile(suffix=".png", delete=False)
crop.save(tmp.name); tmp.close()
try:
    out = subprocess.run(["tesseract", tmp.name, "stdout", "-l", "eng", "--psm", "6"],
                         capture_output=True, text=True, timeout=120).stdout
except FileNotFoundError:
    emit({"ok": False, "ff": [], "error": "tesseract not installed"}, 1)
except Exception as e:
    emit({"ok": False, "ff": [], "error": f"tesseract failed: {e}"}, 1)
finally:
    os.unlink(tmp.name)
ff = []
for line in out.splitlines():
    line = line.strip().lstrip("|").strip()
    m = re.match(r"^(\d+(?:[.,]\d+)?)$", line)
    if m:
        ff.append(float(m.group(1).replace(",", ".")))
emit({"ok": True, "ff": ff, "width": w, "height": h, "crop_x": [x0, x1]}, 0)