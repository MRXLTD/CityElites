<?php

namespace Tests\Feature;

use Tests\TestCase;

/** Every crown is made from one drawing, design/brand/crown.svg, by clients/scripts/brand-mark.php. */
class LogoMarkTest extends TestCase
{
    private const CATALOG = 'clients/apps/ios/Packages/DesignSystem/Sources/DesignSystem/Resources/Brand.xcassets';

    private function read(string $file): string
    {
        $this->assertFileExists(base_path($file));

        return (string) file_get_contents(base_path($file));
    }

    public function test_every_vector_is_the_drawing_itself(): void
    {
        $drawing = $this->read('design/brand/crown.svg');
        $this->assertSame(2, preg_match_all('/id="(crown|bar)" d="([^"]+)"/', $drawing, $found));
        ['crown' => $crown, 'bar' => $bar] = array_combine($found[1], $found[2]);

        $made = [
            'clients/packages/ui/src/components/mark.ts' => [$crown, $bar],
            'public/favicon.svg' => [$crown, $bar],
            self::CATALOG.'/MarkCrown.imageset/MarkCrown.svg' => [$crown],
            self::CATALOG.'/MarkBar.imageset/MarkBar.svg' => [$bar],
        ];
        foreach ($made as $file => $paths) {
            foreach ($paths as $path) {
                $this->assertStringContainsString($path, $this->read($file), "Run clients/scripts/brand-mark.php: $file is not the drawing");
            }
        }

        $this->assertSame(1, preg_match('/viewBox="0 0 (\d+) (\d+)"/', $drawing, $box));
        $this->assertStringContainsString("aspect-ratio: {$box[1]} / {$box[2]};", $this->read('clients/packages/ui/src/styles.css'));
        $this->assertStringContainsString(".aspectRatio({$box[1]} / {$box[2]},", $this->read('clients/apps/ios/Packages/DesignSystem/Sources/DesignSystem/Components/Components.swift'));
    }

    public function test_the_marks_on_the_iphone_stay_vectors(): void
    {
        foreach (['MarkCrown', 'MarkBar'] as $name) {
            $set = json_decode($this->read(self::CATALOG."/$name.imageset/Contents.json"), true);
            $this->assertSame("$name.svg", $set['images'][0]['filename']);
            $this->assertTrue($set['properties']['preserves-vector-representation']);
            $this->assertSame('template', $set['properties']['template-rendering-intent']);
        }
    }

    public function test_an_app_icon_is_1024_wide_and_has_no_alpha_channel(): void
    {
        $icons = glob(base_path('clients/apps/ios/App/Assets.xcassets/AppIcon*.appiconset/AppIcon-1024.png'));
        $this->assertCount(11, $icons, 'One for every accent');
        foreach ($icons as $icon) {
            $header = (string) file_get_contents($icon, false, null, 0, 26);
            $this->assertSame([1024, 1024], array_values(unpack('N2', $header, 16)), $icon);
            $this->assertSame(2, ord($header[25]), "$icon: plain colours, or the App Store refuses it");
        }
    }

    public function test_the_browser_and_a_notification_show_the_crown(): void
    {
        $page = $this->read('clients/apps/web/index.html');
        foreach (['/favicon.ico', '/favicon.svg', '/apple-touch-icon.png'] as $icon) {
            $this->assertStringContainsString("href=\"$icon", $page);
            $this->assertFileExists(public_path($icon));
        }

        $this->assertSame(1, preg_match("/badge: '([^']+)'/", $this->read('public/push-sw.js'), $badge));
        $this->assertSame('/push-badge.png', $badge[1]);
        $this->assertSame([96, 96], array_slice(getimagesize(public_path($badge[1])), 0, 2));
    }
}
