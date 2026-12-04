<?php

/**
 * Copyright (c) Since 2026 InnoCMS - All Rights Reserved
 *
 * @link       https://www.innocms.com
 * @author     InnoCMS <team@innoshop.com>
 * @license    https://opensource.org/licenses/OSL-3.0 Open Software License (OSL 3.0)
 */

namespace InnoCMS\Panel\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\View;
use InnoCMS\Panel\Events\HeaderItemsCollecting;
use InnoCMS\Panel\Tests\TestCase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Traits\CreatesAdmin;

/**
 * Panel header 通用扩展点（cmspacks/panel#26）：插件经 HeaderItemsCollecting
 * 事件往全后台 header 右侧挂条目视图。
 *
 * - 无监听 = 空数组 = 渲染零差异（AC1）
 * - addItem 的视图经 @include 渲染在每个 panel 页 header（AC2）
 * - 条目按添加顺序输出、data 原样透传、同视图可多次添加（AC3）
 */
class HeaderItemsCollectingTest extends TestCase
{
    use CreatesAdmin;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        View::addNamespace('panel-header-stub', __DIR__.'/stubs/header-items');
    }

    #[Test]
    public function header_has_no_stub_item_without_listeners(): void
    {
        $admin = $this->createAdmin();

        $this->actingAs($admin, 'admin')
            ->get(panel_route('dashboard.index'))
            ->assertOk()
            ->assertDontSee('data-header-item-stub', false);
    }

    #[Test]
    public function registered_items_render_on_panel_pages(): void
    {
        Event::listen(HeaderItemsCollecting::class, function (HeaderItemsCollecting $collecting) {
            $collecting->addItem('panel-header-stub::item', ['marker' => 'vod-chip']);
        });
        $admin = $this->createAdmin();

        foreach (['dashboard.index', 'articles.index'] as $route) {
            $this->actingAs($admin, 'admin')
                ->get(panel_route($route))
                ->assertOk()
                ->assertSee('data-header-item-stub="vod-chip"', false);
        }
    }

    #[Test]
    public function helper_returns_items_in_order_with_data_passthrough(): void
    {
        Event::listen(HeaderItemsCollecting::class, function (HeaderItemsCollecting $collecting) {
            $collecting->addItem('panel-header-stub::item', ['marker' => 'first'])
                ->addItem('panel-header-stub::item', ['marker' => 'second'])
                ->addItem('panel-header-stub::other');
        });

        $items = panel_header_items();

        $this->assertSame([
            ['view' => 'panel-header-stub::item', 'data' => ['marker' => 'first']],
            ['view' => 'panel-header-stub::item', 'data' => ['marker' => 'second']],
            ['view' => 'panel-header-stub::other', 'data' => []],
        ], $items);

        // 两个同名条目都渲染，且 data 各自透传（AC3）
        $admin = $this->createAdmin();
        $html  = $this->actingAs($admin, 'admin')
            ->get(panel_route('dashboard.index'))->assertOk()->getContent();
        $this->assertStringContainsString('data-header-item-stub="first"', $html);
        $this->assertStringContainsString('data-header-item-stub="second"', $html);
    }
}
