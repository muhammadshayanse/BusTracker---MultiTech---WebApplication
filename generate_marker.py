"""
Generate bus-marker.png (512x512, transparent) from bus-marker.svg
Run: python generate_marker.py
Requires: pip install cairosvg   (or pip install Pillow for fallback)
"""
import os, sys

SVG = os.path.join(os.path.dirname(__file__), "assets", "icons", "bus-marker.svg")
PNG = os.path.join(os.path.dirname(__file__), "assets", "icons", "bus-marker.png")

def via_cairosvg():
    import cairosvg
    cairosvg.svg2png(url=SVG, write_to=PNG, output_width=512, output_height=512)
    print(f"[cairosvg] Saved → {PNG}")

def via_pillow():
    """Fallback: draw the marker programmatically with Pillow."""
    from PIL import Image, ImageDraw

    SIZE = 512
    img  = Image.new("RGBA", (SIZE, SIZE), (0, 0, 0, 0))
    d    = ImageDraw.Draw(img)

    cx, cy, R = 256, 256, 230

    # Shadow (cheap approximation: slightly larger dark circle, blurred)
    shadow = Image.new("RGBA", (SIZE, SIZE), (0, 0, 0, 0))
    sd = ImageDraw.Draw(shadow)
    sd.ellipse([cx-R+4, cy-R+8, cx+R+4, cy+R+8], fill=(0, 0, 0, 45))
    from PIL.ImageFilter import GaussianBlur
    shadow = shadow.filter(GaussianBlur(10))
    img = Image.alpha_composite(img, shadow)
    d = ImageDraw.Draw(img)

    # White circle
    d.ellipse([cx-R, cy-R, cx+R, cy+R], fill=(255, 255, 255, 255))
    # Red border
    for t in range(7):
        r = R - t
        d.ellipse([cx-r, cy-r, cx+r, cy+r], outline=(255, 75, 75, 255), width=1)

    # ── Top-view bus ──
    RED   = (255, 75,  75,  255)
    DARK  = (28,  43,  58,  255)
    WHITE = (255, 255, 255, 255)
    WHEEL = (45,  45,  45,  255)
    BUMP  = (180, 20,  20,  255)

    def rr(x0, y0, x1, y1, r, fill):
        """Rounded rect via pieslice+rectangle combo (Pillow ≥9 has rounded_rectangle)."""
        try:
            d.rounded_rectangle([x0, y0, x1, y1], radius=r, fill=fill)
        except AttributeError:
            d.rectangle([x0, y0, x1, y1], fill=fill)

    # Body
    rr(168, 118, 344, 394, 28, RED)
    # Roof
    rr(178, 128, 334, 384, 20, WHITE)
    # Front windshield
    rr(192, 136, 320, 188, 10, DARK)
    # Rear window
    rr(200, 322, 312, 362, 8, DARK)
    # Side windows L
    for y in (210, 252, 294):
        rr(182, y, 216, y+28, 6, DARK)
    # Side windows R
    for y in (210, 252, 294):
        rr(296, y, 330, y+28, 6, DARK)
    # Bumpers
    rr(178, 128, 334, 138, 5, BUMP)
    rr(178, 374, 334, 384, 5, BUMP)
    # Wheels
    for x in (148, 336):
        rr(x, 148, x+28, 192, 10, WHEEL)
        rr(x, 318, x+28, 362, 10, WHEEL)
    # Direction dot
    d.ellipse([248, 150, 264, 166], fill=RED)

    img.save(PNG, "PNG", optimize=True)
    print(f"[Pillow]   Saved → {PNG}")

try:
    via_cairosvg()
except ImportError:
    print("cairosvg not found, using Pillow fallback...")
    try:
        via_pillow()
    except ImportError:
        print("ERROR: install cairosvg or Pillow:  pip install cairosvg")
        sys.exit(1)
