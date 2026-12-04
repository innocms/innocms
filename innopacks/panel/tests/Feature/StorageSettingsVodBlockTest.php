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
use Illuminate\Support\Facades\DB;
use InnoCMS\Common\Repositories\SettingRepo;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Tests\Traits\CreatesAdmin;

/**
 * cmspacks/panel#8 存储设置页「腾讯云 VOD 视频云」独立配置区块：
 *
 * - AC1 五字段以 name 提交，落 settings 表 space=system（storage_vod_*）
 * - AC2 密钥三项 type=password 且 value 恒空——绝不回显存量值（红线，
 *   与 cmsplugins/CourseAdmin#102 已拍板口径一致）；AppID/任务流名非敏感可回显
 * - AC3 区块说明写明「只管视频链路，文件存储仍走上方存储驱动」
 * - 形态：独立区块（不进存储驱动下拉——下拉选中的语义是全站文件存储切换，
 *   VOD 拒收图片，误选会导致全站图片上传失败）
 *
 * 为什么继承宿主 Tests\TestCase：包内基类无宿主 autoload-dev 映射（同 MediaExtraDriversTest）。
 */
class StorageSettingsVodBlockTest extends TestCase
{
    use CreatesAdmin;
    use RefreshDatabase;

    private const SECRET_NAMES = ['storage_vod_secret_id', 'storage_vod_secret_key', 'storage_vod_callback_token'];

    private const FIELD_NAMES = ['storage_vod_app_id', 'storage_vod_procedure', ...self::SECRET_NAMES];

    private function getSettingsPage(): string
    {
        $admin = $this->createAdmin();

        return $this->actingAs($admin, 'admin')->get(panel_route('settings.index'))->assertOk()->getContent();
    }

    #[Test]
    public function it_renders_vod_block_with_five_named_inputs(): void
    {
        $html = $this->getSettingsPage();

        $this->assertStringContainsString('data-storage-section="vod"', $html, '必须有 VOD 独立配置区块');
        foreach (self::FIELD_NAMES as $name) {
            $this->assertStringContainsString('name="'.$name.'"', $html, "VOD 区块必须含 named input $name");
        }
        $this->assertStringContainsString(__('panel/setting.storage_vod_section'), $html, '区块标题必须渲染');
    }

    #[Test]
    public function it_persists_five_vod_keys_into_system_space(): void
    {
        $admin = $this->createAdmin();

        $page = $this->actingAs($admin, 'admin')->get(panel_route('settings.index'))->assertOk()->getContent();
        $this->assertSame(
            1,
            preg_match('/<form\b[^>]*\bid="app-form"[^>]*>/s', $page, $formTag),
            '设置页必须渲染出 app-form 表单（防落 error 兜底视图假 200）'
        );
        $this->assertSame(
            1,
            preg_match('/\baction="([^"]+)"/', $formTag[0], $action),
            'app-form 必须带 action'
        );

        $this->put($action[1], [
            'storage_vod_app_id'         => '1251003462',
            'storage_vod_procedure'      => 'course_hls_v1',
            'storage_vod_secret_id'      => 'sys_secret_id',
            'storage_vod_secret_key'     => 'sys_secret_key',
            'storage_vod_callback_token' => 'sys_token',
        ])->assertRedirect();

        foreach ([
            'storage_vod_app_id'         => '1251003462',
            'storage_vod_procedure'      => 'course_hls_v1',
            'storage_vod_secret_id'      => 'sys_secret_id',
            'storage_vod_secret_key'     => 'sys_secret_key',
            'storage_vod_callback_token' => 'sys_token',
        ] as $name => $value) {
            $row = DB::table('settings')->where('space', 'system')->where('name', $name)->first();
            $this->assertNotNull($row, "设置键 $name 应落 settings 表（space=system）");
            $this->assertSame($value, (string) $row->value);
        }
    }

    #[Test]
    public function it_echoes_non_secret_fields_but_never_secret_values(): void
    {
        $repo = SettingRepo::getInstance();
        $repo->updateSystemValue('storage_vod_app_id', '1251003462');
        $repo->updateSystemValue('storage_vod_procedure', 'course_hls_v1');
        $repo->updateSystemValue('storage_vod_secret_id', 'super_secret_id_value');
        $repo->updateSystemValue('storage_vod_secret_key', 'super_secret_key_value');
        $repo->updateSystemValue('storage_vod_callback_token', 'super_token_value');
        // 生产 load_settings() 口径重载（同请求内让 system_setting() 立即可见）
        config(['inno' => $repo->groupedSettings()]);

        $html = $this->getSettingsPage();

        $this->assertStringContainsString('value="1251003462"', $html, 'AppID 非敏感，必须回显存量值');
        foreach (self::SECRET_NAMES as $name) {
            $this->assertSame(
                1,
                preg_match('/<input[^>]*type="password"[^>]*name="'.$name.'"/', $html),
                "密钥输入框 $name 必须 type=password"
            );
        }
        $this->assertStringNotContainsString('super_secret_id_value', $html, '密钥值绝不回显（红线）');
        $this->assertStringNotContainsString('super_secret_key_value', $html, '密钥值绝不回显（红线）');
        $this->assertStringNotContainsString('super_token_value', $html, '密钥值绝不回显（红线）');
    }

    #[Test]
    public function it_states_video_only_scope_in_block_description(): void
    {
        $html = $this->getSettingsPage();

        $this->assertStringContainsString(
            __('panel/setting.storage_vod_section_desc'),
            $html,
            '区块说明必须写明只管视频链路、文件存储仍走上方驱动'
        );
    }

    #[Test]
    public function it_offers_vod_as_dropdown_option_in_independent_container(): void
    {
        // 用户实测反馈（2026-12-01）：旧形态把 VOD 区块放进了 #cloudStorageFields 容器——
        // 该容器只在下拉选中云厂商时显示，结果 VOD 配置「选了 COS 才出现」，
        // 看起来像整合进 COS。拍板改形态：VOD 进下拉作为可选配置项，
        // 选中 VOD → 显示独立 VOD 表单（云存储凭证区隐藏）。
        // 注意：此下拉只决定「显示哪组配置」，不写 media_driver——全站文件存储
        // 切换仍在媒体库存储配置弹窗（VOD 不作为文件存储后端）。
        $html = $this->getSettingsPage();

        $this->assertStringContainsString('<option value="vod">', $html, '存储驱动下拉必须提供「腾讯云 VOD」选项');

        // VOD 容器必须与 cloudStorageFields 平级——嵌套在内会随云厂商选中/隐藏（bug 实锤）。
        // 判据：两容器开标签之间的 div 必须配平（嵌套时 cloudStorageFields 自身开标签悬空）。
        $cloudAt = strpos($html, 'id="cloudStorageFields"');
        $vodAt   = strpos($html, 'id="vodStorageFields"');
        $this->assertNotFalse($vodAt, 'VOD 表单必须有独立容器 #vodStorageFields');
        $segment = substr($html, (int) $cloudAt, (int) $vodAt - (int) $cloudAt);
        $this->assertSame(
            substr_count($segment, '<div'),
            substr_count($segment, '</div>'),
            '#vodStorageFields 不得嵌套在 #cloudStorageFields 内部'
        );

        // 下拉联动：选 vod 显示 VOD 表单并隐藏云存储区；选云厂商/local 隐藏 VOD 表单
        $this->assertStringContainsString("driver === 'vod'", $html, '切换脚本必须识别 vod 选项');
        $this->assertGreaterThanOrEqual(
            2,
            substr_count($html, 'vodStorageFields'),
            '切换脚本必须对 VOD 容器做 show/hide 联动（容器本身 + 脚本引用）'
        );
    }
}
