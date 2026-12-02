<?php
/* Copyright (C) 2026 THERSANE www.thersane.fr
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <https://www.gnu.org/licenses/>.
 */

/**
 * \file    inbox/test/phpunit/InboxAccentGreysTest.php
 * \ingroup inbox
 * \brief   Greys of the look (1.169.0): tinted in the dark theme by default, with the hue of the dark accent
 */

// From the command line only, never from the web: test/ stays in the Git branches
if (PHP_SAPI !== 'cli') {
	http_response_code(404);
	exit;
}

require_once dirname(__DIR__, 2).'/lib/inboxapp.lib.php';

/**
 * Tests of inboxLookTokens() for the greys
 */
class InboxAccentGreysTest extends InboxTestCase
{
	/**
	 * Hue of a colour, in degrees (-1 for a grey)
	 *
	 * @param string $hex #rrggbb
	 * @return int
	 */
	protected function hue($hex)
	{
		list($r, $g, $b) = sscanf($hex, '#%02x%02x%02x');
		$max = max($r, $g, $b);
		$min = min($r, $g, $b);
		if ($max === $min) {
			return -1;
		}
		$d = $max - $min;
		$h = $max === $r ? ($g - $b) / $d + ($g < $b ? 6 : 0) : ($max === $g ? ($b - $r) / $d + 2 : ($r - $g) / $d + 4);

		return (int) round($h * 60) % 360;
	}

	/**
	 * Default: tinted in the dark theme only, the light theme keeps its pure greys
	 *
	 * @return void
	 */
	public function testDefaultTintsTheDarkThemeOnly()
	{
		$t = inboxLookTokens('#2a78d6');
		$this->assertSame('#f7f7f8', $t['light']['bg-pane'], 'light greys stay pure');
		$this->assertNotSame('#18181b', $t['dark']['bg'], 'dark greys tinted');
		$this->assertEqualsWithDelta($this->hue('#2a78d6'), $this->hue($t['dark']['bg']), 3);

		$n = inboxLookTokens('#2a78d6', '', 'neutral');
		$this->assertSame('#18181b', $n['dark']['bg']);
		$a = inboxLookTokens('#2a78d6', '', 'accent');
		$this->assertNotSame('#c1c1c7', $a['light']['border-strong'], 'accent tints both themes');
	}

	/**
	 * An accent chosen for the dark theme gives its hue to the dark greys, a grey one leaves them pure
	 *
	 * @return void
	 */
	public function testDarkGreysFollowTheDarkAccent()
	{
		$t = inboxLookTokens('#8a2b6e', '#2a78d6', 'dark');
		$this->assertEqualsWithDelta($this->hue('#2a78d6'), $this->hue($t['dark']['bg']), 3);
		$this->assertSame('#2a78d6', $t['dark']['accent']);

		$g = inboxLookTokens('#8a2b6e', '#9a9a9a', 'dark');
		$this->assertSame('#18181b', $g['dark']['bg']);
	}

	/**
	 * The texts of the dark theme keep the contrast of the pure greys (less tinted than the backgrounds)
	 *
	 * @return void
	 */
	public function testDarkTextsKeepTheirContrast()
	{
		$t = inboxLookTokens('#8a2b6e', '#7c6cf0', 'dark');
		$n = inboxLookTokens('#8a2b6e', '#7c6cf0', 'neutral');
		$lum = function ($hex) {
			$l = array_map(function ($v) {
				$v /= 255;
				return $v <= 0.03928 ? $v / 12.92 : pow(($v + 0.055) / 1.055, 2.4);
			}, sscanf($hex, '#%02x%02x%02x'));
			return 0.2126 * $l[0] + 0.7152 * $l[1] + 0.0722 * $l[2];
		};
		$contrast = function ($a, $b) use ($lum) {
			return (max($lum($a), $lum($b)) + 0.05) / (min($lum($a), $lum($b)) + 0.05);
		};
		foreach (array('text', 'text-muted', 'text-faint') as $k) {
			$this->assertGreaterThan($contrast($n['dark'][$k], $n['dark']['bg-pane']) - 0.15, $contrast($t['dark'][$k], $t['dark']['bg-pane']), $k);
		}
	}
}
