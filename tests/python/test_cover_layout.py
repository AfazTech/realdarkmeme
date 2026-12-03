"""Regression tests for auto-sized Persian cover text."""
import sys
import tempfile
import unittest
from pathlib import Path
from unittest.mock import patch
from PIL import Image

sys.path.insert(0, str(Path(__file__).resolve().parents[2] / 'engine'))
import make


class CoverLayoutTest(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory()
        self.addCleanup(self.temp.cleanup)
        self.cover = Path(self.temp.name) / 'cover.png'
        Image.new('RGBA', (1086, 1448), (255, 255, 255, 255)).save(self.cover)
        self.font = make.font_path('')

    def test_auto_reflows_ocr_with_four_lines(self):
        title = 'این یک متن فارسی است\nبرای آزمایش موتور رندر\nو چیدمان متن\nدر تصویر کاور\n'
        with patch.object(make, 'draw_mixed_title', wraps=make.draw_mixed_title) as draw:
            make.write_title(self.cover, title, self.font, title_max_lines=3)
        lines = [call.args[1] for call in draw.call_args_list]
        self.assertLessEqual(len(lines), 3)
        self.assertEqual(' '.join(lines).split(), title.split())

    def test_auto_preserves_line_breaks_when_they_fit(self):
        title = 'سطر اول\nسطر دوم'
        with patch.object(make, 'draw_mixed_title', wraps=make.draw_mixed_title) as draw:
            make.write_title(self.cover, title, self.font, title_max_lines=3)
        self.assertEqual([call.args[1] for call in draw.call_args_list], title.splitlines())

    def test_fixed_size_still_respects_explicit_line_limit(self):
        with self.assertRaises(ValueError):
            make.write_title(self.cover, 'یک\nدو\nسه\nچهار', self.font, font_size=50, title_max_lines=3)


if __name__ == '__main__':
    unittest.main()
