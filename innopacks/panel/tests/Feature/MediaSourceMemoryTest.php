<?php

/**
 * Copyright (c) Since 2026 InnoCMS - All Rights Reserved
 *
 * @link       https://www.innocms.com
 * @author     InnoCMS <team@innoshop.com>
 * @license    https://opensource.org/licenses/OSL-3.0 Open Software License (OSL 3.0)
 */

namespace InnoCMS\Panel\Tests\Feature;

use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * cmspacks/panel#24 媒体库存储源记忆：优先级 = 记忆 > 语境 > 兜底 files。
 *
 * - AC1 打开时源解析先于首次加载（resolveSource 先于 loadFolders，首次请求即正确源）；
 * - AC2 记忆按媒体类型分键（media_last_source_<type>）+ 合法性校验（声明/句柄/contexts）；
 * - AC3 显式确认回写（扩展卡片回写 key、文件系统卡片回写 files——显式回 files 压过语境默认）；
 * - AC4 语境自动选中保留且真正生效（修复 panel#6 只翻标签不重载的半残：
 *   2026-12-02 Playwright 实锤——type=video 打开标签已是扩展源、列表/左树还是 files 数据）；
 * - AC5 弹窗打开预选当前源卡片（扩展态 driver: 前缀，files 态全局驱动名）；
 * - AC6 记忆只认显式确认（resolveSource 不回写）。
 *
 * 厂商无关红线不变：判定全按 extraDrivers[].contexts 注册契约，核心文件零厂商词。
 */
class MediaSourceMemoryTest extends TestCase
{
    private function footer(): string
    {
        return (string) file_get_contents(__DIR__.'/../../resources/views/media/partials/_footer.blade.php');
    }

    #[Test]
    public function it_has_per_type_source_memory_keys_with_localstorage_guard(): void
    {
        // T1→AC2：记忆键按媒体类型分键（video/image/all 互不踩），读写都有 try/catch 守卫
        $footer = $this->footer();

        $this->assertStringContainsString("'media_last_source_' +", $footer, '记忆键前缀必须是 media_last_source_');
        $this->assertStringContainsString('this.fileType || \'all\'', $footer, '键尾必须是当前 fileType（缺省 all）');
        $this->assertStringContainsString(
            'localStorage.getItem(this.sourceMemoryKey())',
            $footer,
            '记忆读取必须走 sourceMemoryKey()'
        );
        $this->assertStringContainsString(
            'localStorage.setItem(this.sourceMemoryKey()',
            $footer,
            '记忆写入必须走 sourceMemoryKey()'
        );
    }

    #[Test]
    public function it_validates_restorable_source_with_declaration_handle_and_contexts(): void
    {
        // T2→AC2：记忆合法性三重校验——mediaConfig 已声明 + 句柄已加载 +（选择器语境）
        // contexts 命中当前类型；type=all 独立页放宽为已注册；files 恒合法
        $footer = $this->footer();

        $this->assertStringContainsString('isSourceRestorable(', $footer, '必须有记忆合法性校验方法');
        $restorableAt = strpos($footer, 'isSourceRestorable(key)');
        $this->assertNotFalse($restorableAt, 'isSourceRestorable(key) 方法定义定位失败');

        $bodyStart = $restorableAt;
        $bodyEnd   = strpos($footer, 'resolveSource()', $bodyStart);
        $this->assertNotFalse($bodyEnd, 'isSourceRestorable 方法体定位失败（下界：resolveSource）');
        $body = substr($footer, $bodyStart, $bodyEnd - $bodyStart);

        $this->assertStringContainsString("key === 'files'", $body, 'files 必须恒合法（显式回 files 压过语境默认）');
        $this->assertStringContainsString('(this.extraDrivers || []).find(d => d.key === key)', $body, '驱动必须在 mediaConfig 已声明');
        $this->assertStringContainsString('(window.mediaExtraDrivers || {})[key]', $body, '驱动句柄必须已加载');
        $this->assertStringContainsString("this.fileType === 'all'", $body, '独立页（type=all）放宽为已注册即可');
        $this->assertStringContainsString('declared.contexts.includes(this.fileType)', $body, '选择器语境必须 contexts 命中（视频源不得劫持 image 选择器）');
    }

    #[Test]
    public function it_resolves_memory_before_contextual_default_before_first_load(): void
    {
        // T3→AC1/AC4：优先级与顺序——resolveSource 里记忆判定先于 contexts 判定；
        // mounted 里 resolveSource 先于 loadFolders（首载一次取对树+列表，顺带修复
        // panel#6 半残：旧 selectContextualDriver 排在 loadFolders 之后且不重载）
        $footer = $this->footer();

        $memoryAt  = strpos($footer, 'localStorage.getItem(this.sourceMemoryKey())');
        $contextAt = strpos($footer, 'contexts.includes(this.fileType)');
        $this->assertNotFalse($memoryAt, '记忆读取定位失败');
        $this->assertNotFalse($contextAt, '语境判定定位失败');
        $this->assertLessThan($contextAt, $memoryAt, '记忆判定必须先于语境默认（记忆 > 语境 > 兜底）');

        $mountedAt = strpos($footer, 'mounted()');
        $this->assertNotFalse($mountedAt, 'mounted 定位失败');
        $resolveAt = strpos($footer, 'this.resolveSource();', $mountedAt);
        $loadAt    = strpos($footer, 'this.loadFolders();', $mountedAt);
        $this->assertNotFalse($resolveAt, 'mounted 必须调用 resolveSource()');
        $this->assertNotFalse($loadAt, 'mounted 必须调用 loadFolders()');
        $this->assertLessThan($loadAt, $resolveAt, '源解析必须先于首次加载（首载即正确源，无双请求错态）');
    }

    #[Test]
    public function it_remembers_explicit_choice_in_both_dialog_branches(): void
    {
        // T4→AC3：只有弹窗「确定」回写记忆——扩展卡片回写驱动 key、文件系统卡片回写 files；
        // 扩展分支回写必须落在既有位置锚（activeSource = key 之后、http.post 之前）
        $footer = $this->footer();

        $rememberAt = strpos($footer, 'rememberSource(key)');
        $this->assertNotFalse($rememberAt, '扩展分支必须回写驱动 key');

        $postAt = strpos($footer, "http.post('media/storage_config'");
        $this->assertNotFalse($postAt, '文件系统分支定位失败');
        $this->assertLessThan($postAt, $rememberAt, '扩展分支回写必须先于 http.post（该分支 return，不落文件系统路径）');

        $this->assertStringContainsString("rememberSource('files')", $footer, '文件系统卡片确认必须回写 files（否则 video 语境永远回不去本地）');
    }

    #[Test]
    public function it_preselects_current_source_card_when_dialog_opens(): void
    {
        // T5→AC5：弹窗打开预选当前源卡片——扩展态 driver: 前缀、files 态全局驱动名
        // （旧版恒 local/全局，扩展态打开时高亮错位）
        $footer = $this->footer();

        $this->assertStringContainsString('syncStorageDialogDriver()', $footer, '必须有弹窗预选方法');
        $driverAt = strpos($footer, "'driver:' + this.activeSource");
        $this->assertNotFalse($driverAt, '扩展态预选必须用 driver: 前缀命名空间');

        $visibleAt = strpos($footer, "'storageConfigDialog.visible'");
        $this->assertNotFalse($visibleAt, '必须有弹窗 visible watcher');
        $this->assertStringContainsString('if (visible)', $footer, 'watcher 必须只在打开时预选');
    }

    #[Test]
    public function it_does_not_write_memory_from_automatic_resolution(): void
    {
        // T6→AC6：记忆只认显式确认——resolveSource 方法体内不得出现 rememberSource
        // （语境自动选中不回写，避免自我强化：自动选过一次就永远回不去）
        $footer = $this->footer();

        $start = strpos($footer, 'resolveSource()');
        $this->assertNotFalse($start, 'resolveSource 定位失败');
        $end = strpos($footer, 'syncStorageDialogDriver()', $start);
        $this->assertNotFalse($end, 'resolveSource 方法体下界定位失败');
        $body = substr($footer, $start, $end - $start);

        $this->assertStringNotContainsString('rememberSource(', $body, '自动解析不得回写记忆（只认显式确认）');
    }

    #[Test]
    public function it_silently_falls_back_to_files_without_clearing_memory(): void
    {
        // T7→AC6：记忆非法（驱动禁用/句柄缺失）→ 静默回落 files 且不清记忆——
        // localStorage.removeItem 不得出现在 resolveSource 方法体内
        $footer = $this->footer();

        $start = strpos($footer, 'resolveSource()');
        $end   = strpos($footer, 'syncStorageDialogDriver()', $start);
        $body  = substr($footer, $start, $end - $start);

        $this->assertStringNotContainsString('removeItem', $body, '回落 files 不得清除记忆（重新启用后应恢复）');
    }

    #[Test]
    public function it_documents_memory_precedence_in_driver_contract(): void
    {
        // T8→契约文档：MediaDriversCollecting docblock 补记忆优先级说明
        $event = (string) file_get_contents(__DIR__.'/../../src/Events/MediaDriversCollecting.php');

        $this->assertStringContainsString('media_last_source_', $event, '契约 docblock 必须说明记忆层键名与优先级');
    }
}
