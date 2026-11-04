"""Membuat ikon PWA FarmaSight (huruf 'F' pada kotak hijau, mengikuti logo di sidebar).
Pemakaian: python scripts/make-icons.py   (butuh Pillow). Hasil: public/icons/*.png"""
import os
from PIL import Image, ImageDraw, ImageFont

BRAND, SIDE = (15, 110, 98), (18, 55, 47)
OUT = os.path.join(os.path.dirname(__file__), "..", "public", "icons")
FONTS = ["/usr/share/fonts/truetype/google-fonts/Inter-Bold.ttf", "/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf",
         "/usr/share/fonts/truetype/liberation/LiberationSans-Bold.ttf"]
FONT = next((f for f in FONTS if os.path.exists(f)), None)
SS = 4   # supersampling untuk tepi halus


def icon(size, *, rounded, glyph_ratio):
    s = size * SS
    img = Image.new("RGBA", (s, s), (0, 0, 0, 0) if rounded else BRAND + (255,))
    d = ImageDraw.Draw(img)
    if rounded:
        d.rounded_rectangle((0, 0, s - 1, s - 1), radius=int(s * 0.22), fill=BRAND + (255,))
    font = ImageFont.truetype(FONT, int(s * glyph_ratio)) if FONT else ImageFont.load_default()
    d.text((s / 2, s / 2), "F", font=font, fill=(255, 255, 255, 255), anchor="mm")
    # titik hijau tua kecil di sudut sebagai penanda "stok" (opsional estetika): dihilangkan agar ikon tetap sederhana
    return img.resize((size, size), Image.LANCZOS)


os.makedirs(OUT, exist_ok=True)
specs = {
    "icon-192.png": (192, True, 0.62),
    "icon-512.png": (512, True, 0.62),
    "icon-maskable-512.png": (512, False, 0.46),     # latar penuh; huruf dalam zona aman 80%
    "apple-touch-icon.png": (180, False, 0.56),      # iOS memberi sudut membulat sendiri; latar harus opak
}
for name, (size, rounded, ratio) in specs.items():
    icon(size, rounded=rounded, glyph_ratio=ratio).save(os.path.join(OUT, name), optimize=True)
    print("dibuat", name, size, "px | font:", os.path.basename(FONT) if FONT else "default")
