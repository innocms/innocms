<?php
/**
 * Copyright (c) Since 2024 InnoCMS - All Rights Reserved
 *
 * @link       https://www.innocms.com
 * @author     InnoCMS <team@innoshop.com>
 * @license    https://opensource.org/licenses/OSL-3.0 Open Software License (OSL 3.0)
 */

namespace InnoCMS\Front\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use InnoCMS\Common\Repositories\CatalogRepo;
use InnoCMS\Common\Repositories\PageRepo;
use InnoCMS\Front\Services\LlmsService;
use InnoCMS\Front\Services\RobotsService;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class SiteTxtTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function robots_default_contains_disallow_and_sitemap(): void
    {
        $content = RobotsService::getInstance()->generate();

        $this->assertStringContainsString('User-agent: *', $content);
        $this->assertStringContainsString('Disallow: /'.panel_name().'/', $content);
        $this->assertStringContainsString('Sitemap: '.url('/sitemap.xml'), $content);
    }

    #[Test]
    public function robots_custom_rules_replace_default(): void
    {
        // system_setting() reads config('inno.system.*'); inject directly so the
        // test does not depend on the install-state gating inside load_settings().
        config(['inno.system.robots_custom_rules' => "User-agent: *\nDisallow: /secret/"]);

        $content = RobotsService::getInstance()->generate();

        $this->assertStringContainsString('Disallow: /secret/', $content);
        $this->assertStringNotContainsString('Sitemap:', $content);

        config(['inno.system.robots_custom_rules' => null]);
    }

    #[Test]
    public function llms_default_contains_links_section(): void
    {
        $content = LlmsService::getInstance()->generate();

        $this->assertStringContainsString('## Links', $content);
        $this->assertStringContainsString('[Home]('.url('/').')', $content);
        $this->assertStringContainsString('Sitemap XML', $content);
    }

    #[Test]
    public function llms_custom_content_replaces_generated_body(): void
    {
        config(['inno.system.llms_custom_content' => '# Custom llms']);

        $content = LlmsService::getInstance()->generate();

        $this->assertEquals('# Custom llms', $content);

        config(['inno.system.llms_custom_content' => null]);
    }

    #[Test]
    public function llms_tolerates_locale_array_settings(): void
    {
        // Some sites store store_name / meta_description as locale-keyed arrays
        // (innoshop.com production case); generation must not crash and must
        // pick the current-locale leaf.
        config([
            'inno.system.store_name'       => ['zh-cn' => '多语言站名', 'en' => 'Localized Site'],
            'inno.system.meta_description' => ['zh-cn' => '多语言描述', 'en' => 'Localized desc'],
        ]);

        $content = LlmsService::getInstance()->generateDefault();

        $this->assertMatchesRegularExpression('/^# (Localized Site|多语言站名)$/m', $content);
        $this->assertMatchesRegularExpression('/^> (Localized desc|多语言描述)$/m', $content);
        $this->assertStringNotContainsString('Array', $content);

        config([
            'inno.system.store_name'       => null,
            'inno.system.meta_description' => null,
        ]);
    }

    #[Test]
    public function llms_lists_active_catalogs_and_pages(): void
    {
        $content = LlmsService::getInstance()->generateDefault();

        $this->assertStringContainsString('## Links', $content);

        $catalogs = CatalogRepo::getInstance()->builder(['active' => true, 'parent_id' => 0])->get();
        foreach ($catalogs as $catalog) {
            $this->assertStringContainsString($catalog->url, $content);
        }

        $pages = PageRepo::getInstance()->builder(['active' => true])->get();
        foreach ($pages as $page) {
            $this->assertStringContainsString($page->url, $content);
        }
    }
}
