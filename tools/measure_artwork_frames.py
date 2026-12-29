"""Measure recorded focus-to-artwork changes; requires Pillow, no device writes.

Input: PNG frames extracted at a fixed frame rate. The focus detector is for
the 1920x1080 Dune row layout downscaled to 960x540. Inspect threshold crossings
visually: a pixel score is not a substitute for checking the correct title.
"""
import argparse
import json
from pathlib import Path
from PIL import Image, ImageChops, ImageStat


def focus(image):
    scores = []
    for column in range(9):
        patch = image.crop((60 + column * 100, 318, 157 + column * 100, 326))
        scores.append(sum(b > 150 and b > r + 12 and r > 110 and g > 90
                          for r, g, b in patch.getdata()))
    return scores.index(max(scores)) if max(scores) > 120 else None


def mean_difference(image, reference, mask=None):
    return sum(ImageStat.Stat(ImageChops.difference(image, reference), mask).mean) / 3


def measure(folder, fps, title_box):
    files = sorted(Path(folder).glob('*.png'))
    changes = []
    previous = None
    for index, file in enumerate(files):
        with Image.open(file) as image:
            current = focus(image.convert('RGB'))
        if current is not None and current != previous:
            changes.append((index, current))
            previous = current
    output = []
    for n, (start, column) in enumerate(changes[1:], 1):
        end = changes[n + 1][0] if n + 1 < len(changes) else min(len(files), start + int(fps * 2.2))
        if end - start < 5:
            continue
        reference_index = max(start + 1, end - 8)
        with Image.open(files[max(0, start - 3)]) as image:
            old = image.convert('RGB').crop(title_box)
        with Image.open(files[reference_index]) as image:
            reference = image.convert('RGB').crop(title_box)
        # Bright changing strokes inside the title area; excludes the info text.
        bright = reference.convert('L').point(lambda value: 255 if value > 100 else 0)
        different = ImageChops.difference(old, reference).convert('L').point(lambda value: 255 if value > 35 else 0)
        mask = ImageChops.multiply(bright, different)
        baseline = mean_difference(old, reference, mask)
        title50 = settled95 = fanart95 = None
        fan_box = (570, 45, 940, 280)
        with Image.open(files[reference_index]) as image:
            fan_reference = image.convert('RGB').crop(fan_box)
        for index in range(start, end - 2):
            with Image.open(files[index]) as image:
                image = image.convert('RGB')
                difference = mean_difference(image.crop(title_box), reference, mask)
                if baseline and title50 is None and difference <= baseline * .5:
                    title50 = round(1000 * (index - start) / fps)
                if baseline and settled95 is None and difference <= baseline * .05:
                    settled95 = round(1000 * (index - start) / fps)
                if fanart95 is None and mean_difference(image.crop(fan_box), fan_reference) < 2:
                    fanart95 = round(1000 * (index - start) / fps)
        output.append(dict(focus_frame=start + 1, column=column, reference_frame=reference_index + 1,
                           title_50pct_ms=title50, title_95pct_ms=settled95,
                           fanart_settled_ms=fanart95, title_signal=round(baseline, 2)))
    return output


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('folder')
    parser.add_argument('--fps', type=float, default=20)
    parser.add_argument('--title-box', nargs=4, type=int, default=(48, 12, 500, 82))
    parser.add_argument('--output', type=Path)
    args = parser.parse_args()
    result = measure(args.folder, args.fps, tuple(args.title_box))
    text = json.dumps(result, indent=2)
    if args.output:
        args.output.write_text(text, encoding='utf-8')
    print(text)
