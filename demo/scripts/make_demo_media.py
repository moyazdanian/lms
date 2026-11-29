#!/usr/bin/env python3
"""Generate every image and video the demo seeder installs.

The output is committed under backend/database/demo-media, so the Docker image
and the seeded demo never depend on an external image service or on the machine
that built it.

    python demo/scripts/make_demo_media.py            # only missing files
    python demo/scripts/make_demo_media.py --force    # regenerate everything

Requires Pillow (images) and imageio-ffmpeg (a static ffmpeg build).
"""

from __future__ import annotations

import argparse
import math
import random
import shutil
import subprocess
import sys
from pathlib import Path

from PIL import Image, ImageDraw, ImageFilter, ImageFont

try:
    import imageio_ffmpeg
except ImportError:  # pragma: no cover - only used when generating media
    imageio_ffmpeg = None

ROOT = Path(__file__).resolve().parents[1]
MEDIA = ROOT / "backend" / "database" / "demo-media"
COVERS = MEDIA / "covers"
AVATARS = MEDIA / "avatars"
BLOG = MEDIA / "blog"
SITE = MEDIA / "site"
PREVIEWS = MEDIA / "videos" / "previews"
LESSONS = MEDIA / "videos" / "lessons"
BUILD = MEDIA / ".build"

FONT_DIR = Path("C:/Windows/Fonts")
FONT_REGULAR = FONT_DIR / "segoeui.ttf"
FONT_BOLD = FONT_DIR / "segoeuib.ttf"
FONT_LIGHT = FONT_DIR / "segoeuil.ttf"

W, H = 1200, 675  # 16:9 covers
SLIDE_W, SLIDE_H = 1600, 900

INK = (246, 248, 255)
MUTED = (166, 175, 197)
BASE = (9, 14, 28)

PALETTE = {
    "indigo": ((99, 102, 241), (56, 189, 248)),
    "violet": ((168, 85, 247), (244, 114, 182)),
    "cyan": ((34, 211, 238), (59, 130, 246)),
    "amber": ((245, 158, 11), (244, 63, 94)),
    "emerald": ((16, 185, 129), (56, 189, 248)),
    "rose": ((244, 63, 94), (251, 191, 36)),
    "slate": ((148, 163, 184), (99, 102, 241)),
}


# ---------------------------------------------------------------------------
# helpers
# ---------------------------------------------------------------------------


def font(path: Path, size: int) -> ImageFont.FreeTypeFont:
    if not path.exists():
        raise SystemExit(f"Missing font: {path}")
    return ImageFont.truetype(str(path), size)


def lerp(a: tuple[int, int, int], b: tuple[int, int, int], t: float) -> tuple[int, int, int]:
    return tuple(round(a[i] + (b[i] - a[i]) * t) for i in range(3))


def diagonal_gradient(
    size: tuple[int, int],
    start: tuple[int, int, int],
    end: tuple[int, int, int],
    angle: float = 35.0,
) -> Image.Image:
    """A smooth two-colour gradient at an arbitrary angle."""
    width, height = size
    small = Image.new("RGB", (160, 90))
    pixels = small.load()
    rad = math.radians(angle)
    dx, dy = math.cos(rad), math.sin(rad)
    for y in range(90):
        for x in range(160):
            xr, yr = x / 159 - 0.5, y / 89 - 0.5
            t = (xr * dx + yr * dy) + 0.5
            pixels[x, y] = lerp(start, end, max(0.0, min(1.0, t)))
    return small.resize(size, Image.Resampling.BICUBIC)


def add_glow(image: Image.Image, xy: tuple[int, int], radius: int, colour: tuple[int, int, int], alpha: int) -> None:
    """Soft radial light bloom."""
    layer = Image.new("RGBA", image.size, (0, 0, 0, 0))
    draw = ImageDraw.Draw(layer)
    for i in range(radius, 0, -6):
        strength = int(alpha * (1 - i / radius) ** 2)
        draw.ellipse(
            (xy[0] - i, xy[1] - i, xy[0] + i, xy[1] + i),
            fill=(*colour, strength),
        )
    layer = layer.filter(ImageFilter.GaussianBlur(36))
    image.alpha_composite(layer)


def add_grid(image: Image.Image, colour: tuple[int, int, int, int], step: int = 48) -> None:
    layer = Image.new("RGBA", image.size, (0, 0, 0, 0))
    draw = ImageDraw.Draw(layer)
    width, height = image.size
    for x in range(0, width, step):
        draw.line((x, 0, x, height), fill=colour, width=1)
    for y in range(0, height, step):
        draw.line((0, y, width, y), fill=colour, width=1)
    image.alpha_composite(layer)


def rounded_panel(image: Image.Image, box, fill, outline=None, radius=28, width=2) -> None:
    layer = Image.new("RGBA", image.size, (0, 0, 0, 0))
    draw = ImageDraw.Draw(layer)
    draw.rounded_rectangle(box, radius=radius, fill=fill, outline=outline, width=width)
    image.alpha_composite(layer)


def text(
    draw: ImageDraw.ImageDraw,
    xy: tuple[int, int],
    value: str,
    face: ImageFont.FreeTypeFont,
    fill=INK,
    anchor: str | None = None,
) -> None:
    draw.text(xy, value, font=face, fill=fill, anchor=anchor)


def wrap(draw: ImageDraw.ImageDraw, value: str, face: ImageFont.FreeTypeFont, max_width: int) -> list[str]:
    words = value.split()
    lines: list[str] = []
    current = ""
    for word in words:
        trial = f"{current} {word}".strip()
        if draw.textlength(trial, font=face) <= max_width or not current:
            current = trial
        else:
            lines.append(current)
            current = word
    if current:
        lines.append(current)
    return lines


def brand_mark(draw: ImageDraw.ImageDraw, x: int, y: int, accent: tuple[int, int, int]) -> None:
    """Small geometric logo: a rounded diamond with a notch."""
    draw.rounded_rectangle((x, y, x + 34, y + 34), radius=10, fill=(*accent, 255))
    draw.polygon([(x + 11, y + 22), (x + 17, y + 10), (x + 23, y + 22)], fill=(12, 18, 34, 255))
    draw.rectangle((x + 16, y + 22, x + 18, y + 27), fill=(12, 18, 34, 255))


def category_pill(draw: ImageDraw.ImageDraw, x: int, y: int, label: str, accent: tuple[int, int, int]) -> int:
    face = font(FONT_BOLD, 17)
    text_width = draw.textlength(label.upper(), font=face)
    width = int(text_width) + 36
    draw.rounded_rectangle((x, y, x + width, y + 34), radius=17, fill=(255, 255, 255, 18), outline=(*accent, 140), width=1)
    draw.text((x + 18, y + 8), label.upper(), font=face, fill=(*accent, 255))
    return width


# ---------------------------------------------------------------------------
# decorative motifs (right-hand side of every cover)
# ---------------------------------------------------------------------------


def motif_fullstack(layer: Image.Image, accent: tuple[int, int, int], accent2: tuple[int, int, int]) -> None:
    draw = ImageDraw.Draw(layer)
    # Two stacked editor windows
    for index, (dx, dy, alpha, colour) in enumerate(
        [(0, 0, 255, accent), (46, 58, 235, accent2), (92, 116, 210, accent)]
    ):
        box = (700 + dx, 150 + dy, 1130 + dx, 430 + dy)
        draw.rounded_rectangle(box, radius=18, fill=(13, 20, 38, alpha), outline=(*colour, 140), width=2)
        draw.rounded_rectangle((box[0], box[1], box[0] + 360, box[1] + 38), radius=18, fill=(255, 255, 255, 10))
        for dot in range(3):
            draw.ellipse((box[0] + 18 + dot * 16, box[1] + 14, box[0] + 24 + dot * 16, box[1] + 20), fill=(*colour, 200))
        for line in range(5):
            width = [250, 190, 280, 150, 220][line]
            draw.rounded_rectangle(
                (box[0] + 26, box[1] + 62 + line * 30, box[0] + 26 + width, box[1] + 70 + line * 30),
                radius=4,
                fill=(*colour, 95 if line % 2 else 150),
            )
    # Floating angle brackets
    face = font(FONT_BOLD, 86)
    draw.text((1010, 430), "</>", font=face, fill=(*accent, 120))


def motif_uiux(layer: Image.Image, accent: tuple[int, int, int], accent2: tuple[int, int, int]) -> None:
    draw = ImageDraw.Draw(layer)
    # Wireframe artboard with component blocks
    draw.rounded_rectangle((710, 140, 1140, 500), radius=26, fill=(13, 20, 38, 245), outline=(*accent, 130), width=2)
    draw.rounded_rectangle((742, 176, 1108, 352), radius=18, fill=(255, 255, 255, 8), outline=(255, 255, 255, 40), width=1)
    draw.rounded_rectangle((742, 176, 950, 352), radius=18, fill=(*accent, 46))
    draw.ellipse((972, 206, 1080, 314), outline=(*accent2, 180), width=3)
    draw.ellipse((1002, 236, 1050, 284), fill=(*accent2, 90))
    draw.rounded_rectangle((742, 376, 910, 420), radius=10, fill=(*accent, 210))
    draw.rounded_rectangle((926, 376, 1108, 420), radius=10, fill=(255, 255, 255, 22))
    draw.rounded_rectangle((742, 440, 850, 476), radius=8, fill=(255, 255, 255, 16))
    draw.rounded_rectangle((864, 440, 972, 476), radius=8, fill=(255, 255, 255, 16))
    # Cursor
    draw.polygon([(1042, 410), (1042, 476), (1058, 460), (1072, 492), (1086, 484), (1072, 454), (1094, 450)], fill=(255, 255, 255, 235))
    # Measuring guides
    draw.line((670, 140, 670, 500), fill=(*accent2, 120), width=2)
    draw.line((660, 140, 680, 140), fill=(*accent2, 160), width=2)
    draw.line((660, 500, 680, 500), fill=(*accent2, 160), width=2)


def motif_data(layer: Image.Image, accent: tuple[int, int, int], accent2: tuple[int, int, int]) -> None:
    draw = ImageDraw.Draw(layer)
    draw.rounded_rectangle((720, 440, 1140, 452), radius=6, fill=(255, 255, 255, 35))
    heights = [88, 150, 112, 214, 266, 196, 300]
    for index, height in enumerate(heights):
        x = 750 + index * 54
        colour = accent if index % 2 == 0 else accent2
        draw.rounded_rectangle((x, 440 - height, x + 32, 440), radius=8, fill=(*colour, 135 + index * 15))
    # Trend line
    points = [(766 + i * 54, 440 - h - 26) for i, h in enumerate(heights)]
    draw.line(points, fill=(255, 255, 255, 190), width=3, joint="curve")
    for point in points:
        draw.ellipse((point[0] - 5, point[1] - 5, point[0] + 5, point[1] + 5), fill=(255, 255, 255, 230))
    # Floating KPI card
    draw.rounded_rectangle((820, 128, 1080, 214), radius=18, fill=(13, 20, 38, 240), outline=(*accent2, 110), width=2)
    draw.text((842, 146), "+38.2%", font=font(FONT_BOLD, 34), fill=(*accent2, 255))
    draw.text((842, 184), "completion rate", font=font(FONT_REGULAR, 16), fill=(255, 255, 255, 150))
    for dot in range(9):
        px = 700 + random.Random(dot).randint(10, 430)
        py = 250 + random.Random(dot + 9).randint(10, 170)
        draw.ellipse((px, py, px + 4, py + 4), fill=(255, 255, 255, 80))


def motif_marketing(layer: Image.Image, accent: tuple[int, int, int], accent2: tuple[int, int, int]) -> None:
    draw = ImageDraw.Draw(layer)
    centre = (930, 310)
    for index, radius in enumerate([190, 148, 106, 64]):
        colour = accent if index % 2 == 0 else accent2
        draw.ellipse(
            (centre[0] - radius, centre[1] - radius, centre[0] + radius, centre[1] + radius),
            outline=(*colour, 120 - index * 15),
            width=2,
        )
    draw.ellipse((centre[0] - 18, centre[1] - 18, centre[0] + 18, centre[1] + 18), fill=(*accent, 230))
    # Arrow hitting the target
    draw.line((700, 470, 880, 355), fill=(255, 255, 255, 190), width=4)
    draw.polygon([(880, 355), (846, 352), (870, 382)], fill=(255, 255, 255, 210))
    # Floating analytics chips
    for x, y, label, colour in [(700, 150, "CTR 4.8%", accent), (1010, 460, "ROAS 6.2x", accent2)]:
        draw.rounded_rectangle((x, y, x + 168, y + 46), radius=12, fill=(13, 20, 38, 235), outline=(*colour, 130), width=1)
        draw.text((x + 17, y + 12), label, font=font(FONT_BOLD, 19), fill=(*colour, 255))


def motif_product(layer: Image.Image, accent: tuple[int, int, int], accent2: tuple[int, int, int]) -> None:
    draw = ImageDraw.Draw(layer)
    draw.line((744, 330, 1120, 330), fill=(255, 255, 255, 55), width=3)
    nodes = [(768, 330, accent), (872, 330, accent2), (978, 330, accent), (1084, 330, accent2)]
    for index, (x, y, colour) in enumerate(nodes):
        draw.ellipse((x - 13, y - 13, x + 13, y + 13), fill=(13, 20, 38, 255), outline=(*colour, 255), width=4)
        draw.rounded_rectangle((x - 62, y - 116, x + 62, y - 46), radius=14, fill=(13, 20, 38, 240), outline=(*colour, 100), width=1)
        draw.text((x - 46, y - 100), f"Q{index + 1}", font=font(FONT_BOLD, 18), fill=(*colour, 255))
        draw.rounded_rectangle((x - 40, y - 74, x + 40, y - 66), radius=4, fill=(255, 255, 255, 60))
        draw.rounded_rectangle((x - 40, y - 60, x + 12, y - 54), radius=3, fill=(255, 255, 255, 35))
    # Kanban cards
    for column, top in enumerate([110, 150, 190]):
        x = 730 + column * 136
        draw.rounded_rectangle((x, top, x + 116, top + 62), radius=10, fill=(255, 255, 255, 10), outline=(*accent2, 80), width=1)
        draw.rounded_rectangle((x + 12, top + 14, x + 92, top + 22), radius=4, fill=(255, 255, 255, 70))
        draw.rounded_rectangle((x + 12, top + 32, x + 66, top + 38), radius=3, fill=(255, 255, 255, 35))


def motif_photography(layer: Image.Image, accent: tuple[int, int, int], accent2: tuple[int, int, int]) -> None:
    draw = ImageDraw.Draw(layer)
    centre = (930, 315)
    # Aperture blades
    for index in range(6):
        angle = math.radians(index * 60 + 15)
        x1 = centre[0] + math.cos(angle) * 190
        y1 = centre[1] + math.sin(angle) * 190
        x2 = centre[0] + math.cos(angle + 2.2) * 190
        y2 = centre[1] + math.sin(angle + 2.2) * 190
        draw.polygon([centre, (x1, y1), (x2, y2)], outline=(*accent, 90), width=2)
    draw.ellipse((centre[0] - 190, centre[1] - 190, centre[0] + 190, centre[1] + 190), outline=(*accent2, 150), width=2)
    draw.ellipse((centre[0] - 74, centre[1] - 74, centre[0] + 74, centre[1] + 74), fill=(*accent, 60), outline=(*accent2, 200), width=2)
    draw.ellipse((centre[0] - 30, centre[1] - 30, centre[0] + 30, centre[1] + 30), fill=(*accent2, 120))
    # Frame corners
    for x, y, sx, sy in [(700, 120, 1, 1), (1160, 120, -1, 1), (700, 510, 1, -1), (1160, 510, -1, -1)]:
        draw.line((x, y, x + 46 * sx, y), fill=(255, 255, 255, 150), width=3)
        draw.line((x, y, x, y + 46 * sy), fill=(255, 255, 255, 150), width=3)


def motif_git(layer: Image.Image, accent: tuple[int, int, int], accent2: tuple[int, int, int]) -> None:
    draw = ImageDraw.Draw(layer)
    main = [(760, 400), (860, 360), (960, 300), (1060, 260)]
    for index in range(len(main) - 1):
        draw.line((main[index], main[index + 1]), fill=(*accent2, 180), width=4)
    for x, y in main:
        draw.ellipse((x - 12, y - 12, x + 12, y + 12), fill=(13, 20, 38, 255), outline=(*accent2, 255), width=4)
    branch = [(860, 360), (900, 450), (1000, 470)]
    draw.line((branch[0], branch[1]), fill=(*accent, 170), width=4)
    draw.line((branch[1], branch[2]), fill=(*accent, 170), width=4)
    for x, y in branch[1:]:
        draw.ellipse((x - 11, y - 11, x + 11, y + 11), fill=(13, 20, 38, 255), outline=(*accent, 255), width=4)
    # Terminal card
    draw.rounded_rectangle((720, 120, 1090, 238), radius=16, fill=(8, 13, 25, 245), outline=(*accent, 100), width=2)
    draw.text((744, 142), "$ git checkout -b feature/demo", font=font(FONT_REGULAR, 20), fill=(*accent, 255))
    draw.text((744, 180), "Switched to a new branch", font=font(FONT_REGULAR, 18), fill=(255, 255, 255, 120))


def motif_typescript(layer: Image.Image, accent: tuple[int, int, int], accent2: tuple[int, int, int]) -> None:
    draw = ImageDraw.Draw(layer)
    for row in range(5):
        for column in range(5):
            x = 740 + column * 82 + (row % 2) * 20
            y = 120 + row * 84
            draw.rounded_rectangle((x, y, x + 56, y + 56), radius=12, fill=(255, 255, 255, 8), outline=(*accent2, 65), width=1)
    face = font(FONT_BOLD, 74)
    draw.text((900, 306), "TS", font=face, fill=(*accent, 210), anchor="mm")
    draw.rounded_rectangle((790, 430, 1070, 490), radius=12, fill=(13, 20, 38, 240), outline=(*accent2, 100), width=1)
    draw.text((812, 448), "{ type: 'safe' }", font=font(FONT_REGULAR, 22), fill=(*accent2, 240))


MOTIFS = {
    "fullstack": motif_fullstack,
    "uiux": motif_uiux,
    "data": motif_data,
    "marketing": motif_marketing,
    "product": motif_product,
    "photography": motif_photography,
    "git": motif_git,
    "typescript": motif_typescript,
}


# ---------------------------------------------------------------------------
# course covers
# ---------------------------------------------------------------------------

COURSES = [
    {
        "slug": "fullstack-react-laravel",
        "category": "Web Development",
        "title": "Full-Stack Web Development with React & Laravel",
        "subtitle": "Build and ship production apps with a typed API, React 19 and MySQL.",
        "instructor": "Marcus Reed",
        "meta": "42 lessons · 6h 20m · Intermediate",
        "palette": "indigo",
        "motif": "fullstack",
    },
    {
        "slug": "ui-ux-foundations",
        "category": "Design",
        "title": "UI/UX Foundations: Wireframe to Prototype",
        "subtitle": "Design interfaces people understand on the first try — then test them.",
        "instructor": "Sarah Chen",
        "meta": "28 lessons · 4h 10m · Beginner",
        "palette": "violet",
        "motif": "uiux",
    },
    {
        "slug": "data-analytics-python-sql",
        "category": "Data & AI",
        "title": "Data Analytics with Python & SQL",
        "subtitle": "Turn raw tables into decisions with pandas, SQL and clear dashboards.",
        "instructor": "Priya Nair",
        "meta": "36 lessons · 5h 05m · Intermediate",
        "palette": "cyan",
        "motif": "data",
    },
    {
        "slug": "digital-marketing-that-converts",
        "category": "Marketing",
        "title": "Digital Marketing That Converts",
        "subtitle": "Positioning, funnels and paid campaigns measured against revenue.",
        "instructor": "Daniel Kim",
        "meta": "24 lessons · 3h 45m · Beginner",
        "palette": "amber",
        "motif": "marketing",
    },
    {
        "slug": "product-management-essentials",
        "category": "Business",
        "title": "Product Management Essentials",
        "subtitle": "From discovery interviews to a roadmap your team can actually ship.",
        "instructor": "Daniel Kim",
        "meta": "22 lessons · 3h 20m · Intermediate",
        "palette": "emerald",
        "motif": "product",
    },
    {
        "slug": "photography-for-the-web",
        "category": "Photography",
        "title": "Photography for the Web: Natural Light",
        "subtitle": "Shoot, grade and export images that stay sharp on every screen.",
        "instructor": "Sarah Chen",
        "meta": "18 lessons · 2h 55m · Beginner",
        "palette": "rose",
        "motif": "photography",
    },
    {
        "slug": "git-github-crash-course",
        "category": "Web Development",
        "title": "Git & GitHub Crash Course",
        "subtitle": "Branches, pull requests and releasing without fear.",
        "instructor": "Marcus Reed",
        "meta": "12 lessons · 1h 40m · Beginner",
        "palette": "slate",
        "motif": "git",
    },
    {
        "slug": "advanced-typescript-patterns",
        "category": "Web Development",
        "title": "Advanced TypeScript Patterns",
        "subtitle": "Types that make impossible states impossible.",
        "instructor": "Marcus Reed",
        "meta": "16 lessons · 2h 30m · Advanced",
        "palette": "indigo",
        "motif": "typescript",
    },
]

AVATAR_PEOPLE = [
    ("ava", "Ava Mitchell", (99, 102, 241), (56, 189, 248)),
    ("marcus", "Marcus Reed", (59, 130, 246), (34, 211, 238)),
    ("sarah", "Sarah Chen", (217, 70, 239), (249, 168, 212)),
    ("priya", "Priya Nair", (16, 185, 129), (45, 212, 191)),
    ("daniel", "Daniel Kim", (245, 158, 11), (251, 113, 133)),
    ("jordan", "Jordan Blake", (139, 92, 246), (96, 165, 250)),
    ("emma", "Emma Wilson", (236, 72, 153), (251, 146, 60)),
    ("liam", "Liam O'Connor", (14, 165, 233), (45, 212, 191)),
    ("noah", "Noah Patel", (234, 179, 8), (34, 197, 94)),
    ("maya", "Maya Thompson", (168, 85, 247), (56, 189, 248)),
    ("alex", "Alex Rivera", (20, 184, 166), (99, 102, 241)),
    ("sofia", "Sofia Rossi", (244, 63, 94), (251, 191, 36)),
    ("ethan", "Ethan Brooks", (99, 102, 241), (16, 185, 129)),
    ("hana", "Hana Suzuki", (236, 72, 153), (168, 85, 247)),
    ("owen", "Owen Clarke", (59, 130, 246), (148, 163, 184)),
    ("chloe", "Chloe Dubois", (251, 146, 60), (244, 63, 94)),
]

BLOG_POSTS = [
    ("how-to-learn-faster", "How to Learn Faster Without Burning Out", "Learning", "indigo"),
    ("portfolio-that-gets-hired", "The Portfolio Project That Gets You Hired", "Career", "violet"),
    ("ai-tools-for-teachers", "Using AI Tools Without Losing Your Voice", "Teaching", "cyan"),
]


def make_cover(course: dict) -> Path:
    accent, accent2 = PALETTE[course["palette"]]
    image = diagonal_gradient((W, H), (10, 16, 32), (17, 25, 46), angle=28).convert("RGBA")
    add_glow(image, (1080, 120), 430, accent, 72)
    add_glow(image, (160, 640), 380, accent2, 40)
    add_grid(image, (255, 255, 255, 7), 48)

    motif_layer = Image.new("RGBA", image.size, (0, 0, 0, 0))
    MOTIFS[course["motif"]](motif_layer, accent, accent2)
    image.alpha_composite(motif_layer.filter(ImageFilter.GaussianBlur(0.3)))

    draw = ImageDraw.Draw(image)
    brand_mark(draw, 72, 58, accent)
    text(draw, (120, 64), "SKILLFORGE", font(FONT_BOLD, 22), fill=(255, 255, 255, 235))
    draw.line((72, 116, 300, 116), fill=(255, 255, 255, 45), width=1)
    text(draw, (72, 132), "EXPERT-LED VIDEO COURSE", font(FONT_REGULAR, 14), fill=(*MUTED, 210))

    pill_y = 184
    category_pill(draw, 72, pill_y, course["category"], accent)

    title_face = font(FONT_BOLD, 58)
    lines = wrap(draw, course["title"], title_face, 600)
    y = 246
    for line in lines[:3]:
        text(draw, (72, y), line, title_face, fill=INK)
        y += 68

    text(draw, (74, y + 10), course["subtitle"], font(FONT_REGULAR, 22), fill=(*MUTED, 255))
    draw.line((72, 552, 620, 552), fill=(255, 255, 255, 28), width=1)

    # Instructor row with avatar-like monogram
    draw.ellipse((72, 576, 122, 626), fill=(*accent, 70), outline=(*accent, 180), width=2)
    initials = "".join(part[0] for part in course["instructor"].split()[:2])
    text(draw, (97, 601), initials, font(FONT_BOLD, 18), fill=(*accent, 255), anchor="mm")
    text(draw, (136, 582), course["instructor"], font(FONT_BOLD, 20), fill=INK)
    text(draw, (136, 607), course["meta"], font(FONT_REGULAR, 15), fill=(*MUTED, 220))

    # subtle bottom accent bar
    draw.rounded_rectangle((72, 644, 72 + 96, 648), radius=2, fill=(*accent, 255))

    return save_jpeg(image.convert("RGB"), COVERS / f"{course['slug']}.jpg", quality=92)


def save_jpeg(image: Image.Image, path: Path, quality=92) -> Path:
    path.parent.mkdir(parents=True, exist_ok=True)
    image.save(path, "JPEG", quality=quality, optimize=True, progressive=True)
    return path


def make_avatar(key: str, name: str, accent, accent2) -> Path:
    size = 512
    image = diagonal_gradient((size, size), (14, 20, 38), (30, 41, 70), angle=45).convert("RGBA")
    add_glow(image, (120, 90), 260, accent, 90)
    add_glow(image, (430, 460), 250, accent2, 70)
    draw = ImageDraw.Draw(image)
    # Soft brand arc behind the monogram (kept simple; rings read as noise at
    # the small sizes avatars are actually rendered at).
    draw.arc((70, 70, 442, 442), start=200, end=340, fill=(255, 255, 255, 45), width=5)
    draw.arc((70, 70, 442, 442), start=20, end=160, fill=(*accent2, 120), width=5)
    initials = "".join(part[0] for part in name.split()[:2]).upper()
    text(draw, (size // 2, size // 2 + 4), initials, font(FONT_BOLD, 172), fill=(255, 255, 255, 240), anchor="mm")
    path = AVATARS / f"{key}.jpg"
    return save_jpeg(image.convert("RGB"), path, quality=90)


def make_blog_cover(slug: str, title: str, label: str, palette: str) -> Path:
    accent, accent2 = PALETTE[palette]
    image = diagonal_gradient((W, H), (10, 16, 32), (18, 27, 48), angle=15).convert("RGBA")
    add_glow(image, (1010, 90), 380, accent, 76)
    add_glow(image, (140, 640), 320, accent2, 45)
    add_grid(image, (255, 255, 255, 6), 64)
    draw = ImageDraw.Draw(image)

    # Large translucent quote/lines motif
    for index in range(5):
        width = 420 - index * 52
        draw.rounded_rectangle((690, 300 + index * 44, 690 + width, 310 + index * 44), radius=6, fill=(255, 255, 255, 12))
    draw.ellipse((900, 120, 1110, 330), outline=(*accent, 70), width=24)

    brand_mark(draw, 72, 58, accent)
    text(draw, (120, 64), "SKILLFORGE JOURNAL", font(FONT_BOLD, 20), fill=(255, 255, 255, 225))
    category_pill(draw, 72, 160, label, accent)

    title_face = font(FONT_BOLD, 64)
    lines = wrap(draw, title, title_face, 760)
    y = 246
    for line in lines[:3]:
        text(draw, (72, y), line, title_face, fill=INK)
        y += 76
    draw.line((72, 560, 500, 560), fill=(*accent, 180), width=3)
    text(draw, (72, 584), "Practical notes from the people teaching here.", font(FONT_REGULAR, 22), fill=(*MUTED, 240))
    return save_jpeg(image.convert("RGB"), BLOG / f"{slug}.jpg", quality=91)


def make_branding() -> tuple[Path, Path]:
    # Horizontal logo for the admin panel and storefront header (transparent).
    logo = Image.new("RGBA", (720, 180), (0, 0, 0, 0))
    draw = ImageDraw.Draw(logo)
    accent, accent2 = PALETTE["indigo"]
    draw.rounded_rectangle((10, 34, 122, 146), radius=30, fill=(*accent, 255))
    draw.rounded_rectangle((28, 52, 104, 128), radius=20, fill=(*accent2, 255))
    draw.polygon([(51, 102), (66, 62), (81, 102)], fill=(8, 13, 26, 255))
    draw.rectangle((62, 100, 70, 116), fill=(8, 13, 26, 255))
    text(draw, (154, 44), "SkillForge", font(FONT_BOLD, 78), fill=(255, 255, 255, 255))
    text(draw, (158, 128), "LEARN · BUILD · SHIP", font(FONT_REGULAR, 18), fill=(*MUTED, 235))
    logo_path = SITE / "skillforge-logo.png"
    logo_path.parent.mkdir(parents=True, exist_ok=True)
    logo.save(logo_path, "PNG")

    icon = Image.new("RGBA", (256, 256), (0, 0, 0, 0))
    draw = ImageDraw.Draw(icon)
    draw.rounded_rectangle((8, 8, 248, 248), radius=60, fill=(11, 17, 33, 255))
    draw.rounded_rectangle((8, 8, 248, 248), radius=60, outline=(*accent, 160), width=3)
    draw.rounded_rectangle((52, 52, 204, 204), radius=42, fill=(*accent, 255))
    draw.rounded_rectangle((76, 76, 180, 180), radius=28, fill=(*accent2, 255))
    draw.polygon([(102, 158), (128, 94), (154, 158)], fill=(8, 13, 26, 255))
    draw.rectangle((121, 152, 135, 178), fill=(8, 13, 26, 255))
    icon_path = SITE / "skillforge-icon.png"
    icon.save(icon_path, "PNG")
    return logo_path, icon_path


# ---------------------------------------------------------------------------
# video slides
# ---------------------------------------------------------------------------


def slide(
    path: Path,
    kicker: str,
    title: str,
    subtitle: str,
    bullets: list[str],
    palette: str,
    index: int,
    total: int,
    accent_override=None,
) -> Path:
    accent, accent2 = PALETTE[palette]
    if accent_override:
        accent = accent_override
    image = diagonal_gradient((SLIDE_W, SLIDE_H), (8, 13, 26), (17, 26, 47), angle=20).convert("RGBA")
    add_glow(image, (1420, 130), 520, accent, 85)
    add_glow(image, (180, 820), 500, accent2, 45)
    add_grid(image, (255, 255, 255, 8), 64)
    draw = ImageDraw.Draw(image)

    brand_mark(draw, 92, 74, accent)
    text(draw, (148, 80), "SKILLFORGE", font(FONT_BOLD, 24), fill=(255, 255, 255, 230))
    text(draw, (92, 132), kicker.upper(), font(FONT_BOLD, 18), fill=(*accent, 255))

    title_face = font(FONT_BOLD, 76)
    lines = wrap(draw, title, title_face, 1080)
    y = 196
    for line in lines[:3]:
        text(draw, (92, y), line, title_face, fill=INK)
        y += 92

    text(draw, (94, y + 16), subtitle, font(FONT_REGULAR, 28), fill=(*MUTED, 255))

    bullet_y = y + 110
    for bullet in bullets[:3]:
        draw.rounded_rectangle((94, bullet_y + 9, 108, bullet_y + 23), radius=4, fill=(*accent, 255))
        text(draw, (128, bullet_y), bullet, font(FONT_REGULAR, 26), fill=(235, 240, 252, 235))
        bullet_y += 58

    # decorative panel on the right, reused per slide number
    draw.rounded_rectangle((1240, 250, 1500, 690), radius=32, fill=(255, 255, 255, 8), outline=(*accent, 90), width=2)
    for line in range(4):
        draw.rounded_rectangle(
            (1276, 316 + line * 64, 1464 - line * 28, 328 + line * 64),
            radius=5,
            fill=(*accent, 120 - line * 18),
        )
    text(draw, (1370, 600), f"{index:02d}", font(FONT_BOLD, 96), fill=(*accent2, 180), anchor="mm")
    text(draw, (1370, 660), f"/ {total:02d}", font(FONT_REGULAR, 22), fill=(255, 255, 255, 130), anchor="mm")

    # progress bar
    draw.rounded_rectangle((92, 790, 1508, 800), radius=5, fill=(255, 255, 255, 26))
    draw.rounded_rectangle((92, 790, 92 + int(1416 * index / total), 800), radius=5, fill=(*accent, 255))
    text(draw, (92, 820), "skillforge.demo · course preview", font(FONT_REGULAR, 18), fill=(255, 255, 255, 120))
    text(draw, (1508, 820), "DEMO", font(FONT_BOLD, 18), fill=(*accent, 200), anchor="ra")

    path.parent.mkdir(parents=True, exist_ok=True)
    image.convert("RGB").save(path, "PNG")
    return path


def ffmpeg_binary() -> str:
    if imageio_ffmpeg:
        return imageio_ffmpeg.get_ffmpeg_exe()
    found = shutil.which("ffmpeg")
    if found:
        return found
    raise SystemExit("ffmpeg not found. Run: python -m pip install imageio-ffmpeg")


def render_video(slides: list[Path], output: Path) -> Path:
    """Crossfade the slide PNGs into a small browser-friendly MP4."""
    ffmpeg = ffmpeg_binary()
    duration = 5.5
    fade = 0.5
    inputs: list[str] = []
    for slide_path in slides:
        inputs += ["-loop", "1", "-t", f"{duration}", "-i", str(slide_path)]

    filters = []
    for index in range(len(slides)):
        filters.append(
            # A slow horizontal pan over a slightly oversized frame: cheap to
            # encode (unlike zoompan on a looped still) and it keeps the video
            # from looking like a frozen slide.
            f"[{index}:v]scale=1408:792,crop=1280:720:"
            f"x='(in_w-out_w)*t/{duration}':y='(in_h-out_h)/2',fps=25,"
            f"setsar=1[v{index}]"
        )

    if len(slides) == 1:
        chain = "[v0]"
    else:
        chain = "[v0]"
        for index in range(1, len(slides)):
            offset = duration * index - fade * index
            label = f"x{index}"
            filters.append(
                f"{chain}[v{index}]xfade=transition=fade:duration={fade}:offset={offset:.3f}[{label}]"
            )
            chain = f"[{label}]"

    total = duration * len(slides) - fade * (len(slides) - 1)
    filters.append(f"{chain}fade=t=in:st=0:d=0.4,fade=t=out:st={total - 0.5:.2f}:d=0.5,format=yuv420p[out]")

    output.parent.mkdir(parents=True, exist_ok=True)
    command = [
        ffmpeg,
        "-y",
        "-hide_banner",
        "-loglevel",
        "error",
        *inputs,
        "-filter_complex",
        ";".join(filters),
        "-map",
        "[out]",
        "-an",
        "-c:v",
        "libx264",
        "-profile:v",
        "high",
        "-level",
        "4.0",
        "-preset",
        "veryfast",
        "-crf",
        "23",
        "-movflags",
        "+faststart",
        "-pix_fmt",
        "yuv420p",
        str(output),
    ]
    subprocess.run(command, check=True)
    return output


def make_course_preview(course: dict) -> Path:
    slug = course["slug"]
    accent, _ = PALETTE[course["palette"]]
    slides_dir = BUILD / slug
    total = 3
    paths = [
        slide(
            slides_dir / "1.png",
            "Course preview",
            course["title"],
            course["subtitle"],
            ["What you will build", course["meta"], f"Taught by {course['instructor']}"],
            course["palette"],
            1,
            total,
        ),
        slide(
            slides_dir / "2.png",
            "Inside the course",
            "Learn by shipping, not by watching.",
            "Every section ends with a project you can put in a portfolio.",
            ["Real-world briefs and starter files", "Short lessons, clear checkpoints", "Feedback-friendly exercises"],
            course["palette"],
            2,
            total,
        ),
        slide(
            slides_dir / "3.png",
            "Start learning today",
            "One purchase. Lifetime access.",
            "Certificate, quizzes and updates are included with every course.",
            ["Watch on any device", "Download lesson resources", "Earn a verifiable certificate"],
            course["palette"],
            3,
            total,
        ),
    ]
    return render_video(paths, PREVIEWS / f"{slug}.mp4")


def make_lesson_video(key: str, title: str, subtitle: str, bullets: list[str], palette: str, index: int) -> Path:
    slides_dir = BUILD / "lessons" / key
    total = 4
    paths = [
        slide(
            slides_dir / "1.png",
            f"Lesson {index:02d}",
            title,
            subtitle,
            bullets,
            palette,
            1,
            total,
        ),
        slide(
            slides_dir / "2.png",
            "Core idea",
            "Start with the smallest working version.",
            "We build it together, then improve it one decision at a time.",
            ["Follow along in the starter repo", "Pause and try each step", "Compare with the finished branch"],
            palette,
            2,
            total,
        ),
        slide(
            slides_dir / "3.png",
            "Common mistakes",
            "The details that cost people hours.",
            "These are the issues students hit most often in this section.",
            ["Read the error, not the stack", "Check the boundary first", "Log the shape of the data"],
            palette,
            3,
            total,
        ),
        slide(
            slides_dir / "4.png",
            "Your turn",
            "Build the checkpoint before moving on.",
            "The next lesson assumes this one is working on your machine.",
            ["Download the exercise files", "Commit a working version", "Mark the lesson complete"],
            palette,
            4,
            total,
        ),
    ]
    return render_video(paths, LESSONS / f"{key}.mp4")


LESSON_VIDEOS = [
    ("fullstack-01", "Setting up the workspace", "PHP, Composer, Node and a database you can reset in seconds.", ["Install the toolchain", "Create the Laravel app", "Run the first migration"], "indigo", 1),
    ("fullstack-02", "Designing the API contract", "Model the resources before writing a single controller.", ["Name the resources", "Choose the response shape", "Version the routes"], "indigo", 2),
    ("fullstack-03", "Building the React data layer", "A small typed client beats a pile of useEffect calls.", ["Create the API client", "Handle loading and error states", "Cache with TanStack Query"], "violet", 3),
    ("fullstack-04", "Shipping to production", "Build, migrate and verify the deployed app end to end.", ["Build the frontend", "Run migrations safely", "Check the health endpoint"], "emerald", 4),
    ("design-01", "From brief to user flow", "Turn a vague request into a testable flow.", ["Write the problem statement", "Map the happy path", "List the edge cases"], "violet", 1),
    ("design-02", "Prototyping in Figma", "Build a clickable prototype without perfect pixels.", ["Set up the frames", "Wire the interactions", "Test with a real person"], "violet", 2),
]


# ---------------------------------------------------------------------------


def main() -> None:
    parser = argparse.ArgumentParser()
    parser.add_argument("--force", action="store_true", help="Regenerate files that already exist")
    args = parser.parse_args()

    for directory in (COVERS, AVATARS, BLOG, SITE, PREVIEWS, LESSONS, BUILD):
        directory.mkdir(parents=True, exist_ok=True)

    def wanted(path: Path) -> bool:
        return args.force or not path.exists() or path.stat().st_size == 0

    for course in COURSES:
        target = COVERS / f"{course['slug']}.jpg"
        if wanted(target):
            print(f"cover  {target.relative_to(MEDIA)}")
            make_cover(course)

    for key, name, accent, accent2 in AVATAR_PEOPLE:
        target = AVATARS / f"{key}.jpg"
        if wanted(target):
            print(f"avatar {target.relative_to(MEDIA)}")
            make_avatar(key, name, accent, accent2)

    for slug, title, label, palette in BLOG_POSTS:
        target = BLOG / f"{slug}.jpg"
        if wanted(target):
            print(f"blog   {target.relative_to(MEDIA)}")
            make_blog_cover(slug, title, label, palette)

    if wanted(SITE / "skillforge-logo.png") or wanted(SITE / "skillforge-icon.png"):
        print("brand  logo + icon")
        make_branding()

    if imageio_ffmpeg is None and shutil.which("ffmpeg") is None:
        print("ffmpeg missing: skipped videos. Install with: python -m pip install imageio-ffmpeg", file=sys.stderr)
        return

    for course in COURSES:
        target = PREVIEWS / f"{course['slug']}.mp4"
        if wanted(target):
            print(f"video  {target.relative_to(MEDIA)}")
            make_course_preview(course)

    for key, title, subtitle, bullets, palette, index in LESSON_VIDEOS:
        target = LESSONS / f"{key}.mp4"
        if wanted(target):
            print(f"video  {target.relative_to(MEDIA)}")
            make_lesson_video(key, title, subtitle, bullets, palette, index)

    # Slide sources are only an intermediate; they are reproducible.
    shutil.rmtree(BUILD, ignore_errors=True)
    print(f"\nDone. Media in {MEDIA}")


if __name__ == "__main__":
    main()
