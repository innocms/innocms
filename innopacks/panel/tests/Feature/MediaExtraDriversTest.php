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
use InnoCMS\Panel\Events\MediaDriversCollecting;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Tests\Traits\CreatesAdmin;

/**
 * cmspacks/panel#3 媒体库扩展驱动核心壳：
 *
 * - AC1 零注册零差异：无监听器时 extraDrivers=[]，不渲染驱动 tab、不加载任何额外 JS；
 * - AC2 注册即生效：监听 MediaDriversCollecting 塞入驱动（key/label/js_url）→
 *   mediaConfig.extraDrivers 注入 + 驱动 tab 渲染 + js_url script 标签出现；
 * - AC3 main / iframe 双形态均生效；
 * - 边界：核心媒体文件不出现任何 vod/course 字样（扩展点必须厂商无关）。
 *
 * 插件侧契约（JS）：驱动 JS 注册 window.mediaExtraDrivers[key] =
 * { list(params), upload({folder,done,fail}), normalize(file) }，核心只做委托
 * （树能力驱动另有 tree/createFolder，契约全文见 Events/MediaDriversCollecting）。
 *
 * 为什么直接继承宿主 Tests\TestCase 而不是包内 InnoCMS\Panel\Tests\TestCase：
 * 宿主 composer.json autoload-dev 没有 InnoCMS\Panel\Tests\ 映射（包内 3 个既有
 * 测试因此一直无法直跑），直跑本文件时父类必须落在已映射的 Tests\ 上。
 */
class MediaExtraDriversTest extends TestCase
{
    use CreatesAdmin;
    use RefreshDatabase;

    private function registerDummyDriver(): void
    {
        Event::listen(MediaDriversCollecting::class, function (MediaDriversCollecting $event) {
            $event->addDriver('dummy', 'Dummy 云盘', '/vendor/dummy/driver.js');
        });
    }

    #[Test]
    public function it_keeps_media_library_untouched_without_any_listener(): void
    {
        $admin = $this->createAdmin();

        $html = $this->actingAs($admin, 'admin')->get(panel_route('media.index'))->assertOk()->getContent();

        $this->assertStringContainsString('extraDrivers: []', $html, '无注册时 mediaConfig.extraDrivers 必须是空数组');
        $this->assertStringNotContainsString('source-tabs', $html, '无注册时不得渲染驱动 tab');
        $this->assertStringNotContainsString('v-for="driver in extraDrivers"', $html, '无注册时弹窗不得渲染扩展驱动卡片');
        $this->assertStringNotContainsString('driver.js', $html, '无注册时不得加载任何扩展驱动 JS');
    }

    #[Test]
    public function it_injects_registered_driver_into_full_page(): void
    {
        $admin = $this->createAdmin();
        $this->registerDummyDriver();

        $html = $this->actingAs($admin, 'admin')->get(panel_route('media.index'))->assertOk()->getContent();

        $this->assertStringContainsString('{"key":"dummy"', $html, 'extraDrivers 必须注入注册的驱动');
        $this->assertStringNotContainsString('source-tabs', $html, 'panel#9 撤 tab：不得再渲染来源标签页');
        $this->assertStringContainsString('v-for="driver in extraDrivers"', $html, '存储配置弹窗必须渲染扩展驱动卡片');
        $this->assertStringContainsString("'driver:' + driver.key", $html, '卡片必须以 driver: 前缀与文件系统驱动选项隔离');
        $this->assertStringContainsString('src="/vendor/dummy/driver.js"', $html, '必须为驱动渲染 js_url script 标签');
    }

    #[Test]
    public function it_injects_registered_driver_into_iframe_form(): void
    {
        $admin = $this->createAdmin();
        $this->registerDummyDriver();

        $html = $this->actingAs($admin, 'admin')->get(panel_route('media.iframe'))->assertOk()->getContent();

        $this->assertStringContainsString('"key":"dummy"', $html, 'iframe 形态 extraDrivers 必须注入');
        $this->assertStringNotContainsString('source-tabs', $html, 'iframe 形态同样撤 tab（panel#9）');
        $this->assertStringContainsString('v-for="driver in extraDrivers"', $html, 'iframe 弹窗必须渲染扩展驱动卡片');
        $this->assertStringContainsString('src="/vendor/dummy/driver.js"', $html, 'iframe 形态必须加载驱动 JS');
    }

    #[Test]
    public function it_collects_drivers_via_event_object(): void
    {
        $event = new MediaDriversCollecting;

        $event->addDriver('a', 'A', '/a.js');
        $event->addDriver('b', 'B', '/b.js');
        $event->addDriver('a', 'A2', '/a2.js'); // 同 key 覆盖，不产生重复 tab

        $drivers = $event->drivers();

        $this->assertSame(
            [
                ['key' => 'a', 'label' => 'A2', 'js_url' => '/a2.js', 'contexts' => []],
                ['key' => 'b', 'label' => 'B', 'js_url' => '/b.js', 'contexts' => []],
            ],
            $drivers,
            'drivers() 必须按注册顺序输出 {key,label,js_url,contexts}，同 key 覆盖'
        );
    }

    #[Test]
    public function it_collects_declared_contexts_with_empty_default(): void
    {
        // panel#6 AC3 前置：contexts 是第 4 个可选参，缺省 []——老注册方（3 参调用）零改动兼容
        $event = new MediaDriversCollecting;

        $event->addDriver('a', 'A', '/a.js');
        $event->addDriver('b', 'B', '/b.js', ['video']);

        $drivers = $event->drivers();

        $this->assertSame([], $drivers[0]['contexts'], '缺省 contexts 必须是空数组');
        $this->assertSame(['video'], $drivers[1]['contexts'], '声明的 contexts 必须原样透传');
    }

    #[Test]
    public function it_auto_selects_contextual_driver_only_when_handler_is_registered(): void
    {
        // panel#6：挂载时 contexts 命中当前 fileType 且句柄已注册 → activeSource 落该驱动 key；
        // 句柄未注册（脚本没加载）不误切死 tab；缺省 contexts=[] 的驱动永不自动选中。
        $footer = (string) file_get_contents(__DIR__.'/../../resources/views/media/partials/_footer.blade.php');

        $this->assertStringContainsString('contexts.includes(this.fileType)', $footer, '挂载时必须按 contexts 命中当前 fileType');
        $this->assertStringContainsString('mediaExtraDrivers || {})[contextual.key]', $footer, '自动选中必须以句柄已注册为前提（防误切死 tab）');
        $this->assertStringContainsString('activeSource = contextual.key', $footer, '命中时 activeSource 必须落到该驱动 key');
    }

    #[Test]
    public function it_delegates_list_upload_and_selection_to_driver_handler(): void
    {
        // 源码扫描：核心壳三接缝（列表 / 上传 / 选中回传）必须委托 window.mediaExtraDrivers，
        // 且切换 tab 的入口存在（T3 → AC2 委托语义）
        $footer  = file_get_contents(__DIR__.'/../../resources/views/media/partials/_footer.blade.php');
        $content = file_get_contents(__DIR__.'/../../resources/views/media/partials/_content.blade.php');

        $this->assertStringContainsString('mediaExtraDrivers', $footer, '核心 JS 必须从 window.mediaExtraDrivers 取驱动句柄');
        $this->assertStringContainsString('handler.list', $footer, '扩展态列表必须委托 handler.list');
        $this->assertStringContainsString('handler.upload', $footer, '扩展态上传必须委托 handler.upload');
        $this->assertStringContainsString('normalizeFile', $footer, '选中回传必须过 normalizeFile');
        $this->assertStringNotContainsString('source-tabs', $content, 'panel#9 撤 tab：内容模板不得再渲染来源标签页');
        $this->assertStringContainsString('v-for="driver in extraDrivers"', $content, '撤 tab 后存储配置弹窗卡片是扩展驱动唯一入口');
    }

    #[Test]
    public function it_switches_to_extension_driver_from_storage_dialog_without_touching_media_driver(): void
    {
        // panel#9：撤掉驱动 tab 后，来源切换唯一入口 = 存储配置弹窗卡片。
        // 卡片确认走 'driver:' 前缀命名空间 → slice 出 key → 本地切 activeSource + 重载列表后
        // 必须 return，绝不落到 http.post('media/storage_config')（那个端点写 media_driver，
        // 是全站文件存储开关，媒体库来源切换不该碰它）。
        $footer = (string) file_get_contents(__DIR__.'/../../resources/views/media/partials/_footer.blade.php');

        $this->assertStringContainsString("indexOf('driver:') === 0", $footer, '弹窗确认必须用 driver: 前缀识别扩展驱动卡片');

        $postAt = strpos($footer, "http.post('media/storage_config'");
        $this->assertNotFalse($postAt, '文件系统驱动确认仍必须走 media/storage_config');

        $sliceAt = strpos($footer, 'slice(7)');
        $this->assertNotFalse($sliceAt, '必须从 driver: 前缀值 slice 出驱动 key');
        $this->assertLessThan($postAt, $sliceAt, '扩展驱动分支必须先于 http.post 处理');

        $switchAt = strpos($footer, 'this.activeSource = key');
        $this->assertNotFalse($switchAt, '确认卡片后必须把 activeSource 切到该驱动 key');
        $this->assertLessThan($postAt, $switchAt, 'activeSource 切换必须发生在 http.post 之前（扩展分支 return，不写 media_driver）');
    }

    #[Test]
    public function it_surfaces_tree_and_create_folder_for_tree_capable_drivers(): void
    {
        // panel#12：树能力驱动（句柄含 tree 函数）激活时，扩展态也呈现「正常媒体库」
        // 形态——左树 + 新建文件夹；树数据与创建全走驱动句柄，核心不碰 media/folders。
        // 无树能力句柄 → 维持平铺（AC2）；files 态零改动（AC3）。
        $footer  = (string) file_get_contents(__DIR__.'/../../resources/views/media/partials/_footer.blade.php');
        $content = (string) file_get_contents(__DIR__.'/../../resources/views/media/partials/_content.blade.php');

        $this->assertStringContainsString("typeof handler.tree === 'function'", $footer, '必须有树能力判定（句柄含 tree 函数才开左树）');
        $this->assertSame(
            3,
            substr_count($content, "activeSource === 'files' || activeTreeHandler"),
            '左树列与新建文件夹按钮必须对树能力驱动开放（panel#28 起含目录右键「新建文件夹」项）'
        );
        $this->assertStringContainsString('treeHandler.tree(', $footer, '扩展态树数据必须委托 handler.tree（懒加载带 parent）');
        $this->assertStringContainsString('createFolder({', $footer, '扩展态新建文件夹必须委托 handler.createFolder');
        $this->assertStringContainsString('folder: currentPath', $footer, 'handler.list 必须透传目录语境');
        $this->assertStringContainsString('folder: this.currentFolder', $footer, 'handler.upload hooks 必须带当前目录语境');
    }

    #[Test]
    public function it_reads_tree_handler_as_computed_property_not_function_call(): void
    {
        // panel#12 回归（2026-12-01 prod 实测）：activeTreeHandler 是 computed（返回
        // 句柄对象），方法体内 `this.activeTreeHandler()` 是对句柄对象做函数调用 →
        // TypeError "this.activeTreeHandler is not a function"——loadFolders /
        // loadTreeNode / submitCreateFolder 三处同步炸在 promise 链之外：VOD tab
        // 左树列表全空、新建文件夹点击无任何响应（无 toast 弹窗不关）。
        // 方法体内必须按属性读取句柄。
        $footer = (string) file_get_contents(__DIR__.'/../../resources/views/media/partials/_footer.blade.php');

        $this->assertSame(
            0,
            substr_count($footer, 'this.activeTreeHandler()'),
            'activeTreeHandler 是 computed，不得当函数调用（TypeError：句柄对象不可调用）'
        );
        $this->assertSame(
            6,
            substr_count($footer, 'const treeHandler = this.activeTreeHandler;'),
            'loadFolders / loadTreeNode / submitCreateFolder / showFolderContextMenu / 目录重命名与删除能力 computed 六处必须按属性读取句柄（panel#28 增后三处）'
        );
    }

    #[Test]
    public function it_reloads_tree_and_scopes_saved_path_per_source_on_driver_switch(): void
    {
        // 2026-12-01 prod 实测：切进扩展驱动（VOD）只刷右列文件列表，左树从未重载
        // ——一直挂着 files 源的旧目录树，「本地/COS/VOD 目录结构都一样」。切源必须
        // 重载左树（loadFolders 内部已含列表刷新，树能力驱动由 handler.tree 供树）。
        // 另：目录语境 localStorage key 原按全站文件存储驱动名存（media_last_path_<driver>），
        // 扩展源与文件存储共用同一份语境记忆互相覆盖——key 必须按源隔离。
        $footer = (string) file_get_contents(__DIR__.'/../../resources/views/media/partials/_footer.blade.php');

        $this->assertSame(
            3,
            substr_count($footer, 'this.loadFolders();'),
            'mounted / 建分类成功 / 切换扩展驱动三处必须重载树'
        );

        // 扩展驱动分支（driver: 前缀）区段内必须走 loadFolders，不得只刷 loadFiles
        $start = strpos($footer, 'const key = driver.slice(7);');
        $this->assertNotFalse($start, '扩展驱动分支定位失败');
        $end = strpos($footer, 'return;', $start);
        $this->assertNotFalse($end, '扩展驱动分支 return 定位失败');
        $branch = substr($footer, $start, $end - $start);
        $this->assertStringContainsString('this.loadFolders();', $branch, '切进扩展驱动必须重载左树（VOD=分类树，不能挂文件存储旧树）');
        $this->assertStringNotContainsString('this.loadFiles();', $branch, '扩展分支不得只刷右列——loadFolders 内部已含列表刷新');

        // 语境 key 按源隔离：files 怀文件存储驱动名，扩展源怀注册 key（存取两处）
        $this->assertSame(
            2,
            substr_count($footer, "'media_last_path_' + (this.activeSource === 'files'"),
            'savedPath key 必须按源隔离，saveCurrentPath/getSavedPath 两处都要'
        );
    }

    #[Test]
    public function it_expands_tree_path_after_driver_create_folder(): void
    {
        // 2026-12-01 prod 实测：树能力驱动下新建子目录后只 loadFolders 重载（树收起
        // 回顶层），新目录藏在父级里「看起来消失了」。对齐 files 源体验（建完自动
        // 进入目录并重展开）：记住目标语境 + 重载 + 逐级展开树链路，新目录立即可见。
        $footer = (string) file_get_contents(__DIR__.'/../../resources/views/media/partials/_footer.blade.php');

        // 展开调用必须落在树能力委托分支内（saveCurrentPath → loadFolders → expand）
        $start = strpos($footer, 'Promise.resolve(treeHandler.createFolder({');
        $this->assertNotFalse($start, '树能力建目录委托分支定位失败');
        $end = strpos($footer, "http.post('media/directories'", $start);
        $this->assertNotFalse($end, 'files 兜底分支定位失败');
        $branch = substr($footer, $start, $end - $start);
        $this->assertStringContainsString('this.saveCurrentPath(target);', $branch, '建完必须记住目标语境（loadFolders 恢复到目标并刷新列表）');
        $this->assertStringContainsString('this.expandTreeHandlerPath(target)', $branch, '建完必须逐级展开到目标路径（新目录立即可见，不得收起回顶层）');

        // 逐级展开实现：lazy 树展开即触发 loadTreeNode 委托驱动；节点 id 由驱动自定
        // （files=路径、扩展驱动=自有 id），核心不猜 key——从已实例化的 childNodes
        // 按 data.path 找下一级
        $this->assertStringContainsString('async expandTreeHandlerPath(targetPath)', $footer, '必须有树能力专用逐级展开实现');
        $this->assertStringContainsString('waitForTreeChild(', $footer, '必须轮询等待 lazy 子级实例化');
        $this->assertStringContainsString('n.data && n.data.path === path', $footer, '子级必须按 data.path 匹配（核心不猜驱动 node key）');
    }

    #[Test]
    public function it_expands_tree_to_saved_path_on_initial_load(): void
    {
        // 2026-12-01 prod 实测补漏：展开到目标路径只在【新建目录】后触发——部署前
        // 建的子目录、或切走再切回来，树都收起在顶层，藏在父级里的子目录「看不见」
        // （数据在库里，用户以为丢了）。加载树时必须恢复上次目录语境：逐级展开到
        // savedPath，与新建目录后的展开复用同一实现。
        $footer = (string) file_get_contents(__DIR__.'/../../resources/views/media/partials/_footer.blade.php');

        // loadFolders 树能力分支内：树加载完成后按 savedPath 展开
        $start = strpos($footer, 'Promise.resolve(treeHandler.tree({ type: this.fileType }))');
        $this->assertNotFalse($start, 'loadFolders 树能力分支定位失败');
        $end = strpos($footer, 'this.updateUploadPath();', $start);
        $this->assertNotFalse($end, 'loadFolders 树能力分支结束定位失败');
        $branch = substr($footer, $start, $end - $start);
        $this->assertStringContainsString('this.expandTreeHandlerPath(savedPath)', $branch, '树加载完成后必须逐级展开到 savedPath（恢复上次目录语境）');
        $this->assertStringContainsString("savedPath && savedPath !== '/'", $branch, '根路径无须展开（守卫必须在，避免空转）');
    }

    #[Test]
    public function it_shows_clickable_active_source_label_in_toolbar(): void
    {
        // panel#14：#9 撤 tab 后「当前在哪个存储」只剩弹窗里的「当前」徽标（要打开
        // 才看得到）和一闪而过的切换 toast——用户上传前不知道文件会进哪个存储。
        // 工具栏左列必须常显当前存储位置徽标（files 态=文件存储驱动名，扩展态=驱动
        // 注册名），点击直达存储配置弹窗（指示器兼切换入口）。
        $footer  = (string) file_get_contents(__DIR__.'/../../resources/views/media/partials/_footer.blade.php');
        $content = (string) file_get_contents(__DIR__.'/../../resources/views/media/partials/_content.blade.php');

        $this->assertStringContainsString('class="media-source-tag"', $content, '工具栏必须常显当前存储位置徽标');
        $this->assertStringContainsString('activeSourceLabel', $content, '徽标必须渲染 activeSourceLabel');

        // 开标签内断言：可点击直达弹窗 + 不挂 v-if（两态常显）
        $tagAt     = strpos($content, 'class="media-source-tag"');
        $openStart = strrpos(substr($content, 0, $tagAt), '<el-tag');
        $tagEnd    = strpos($content, '>', $tagAt);
        $this->assertNotFalse($openStart, 'media-source-tag 必须落在 el-tag 开标签上');
        $openTag = substr($content, $openStart, $tagEnd - $openStart + 1);
        $this->assertStringNotContainsString('v-if', $openTag, '徽标必须常显（files/扩展两态都渲染，不得挂 v-if）');
        $this->assertStringContainsString(
            '@click="storageConfigDialog.visible = true"',
            $openTag,
            '点击徽标必须直达存储配置弹窗（不必再找右上角 ⚙）'
        );

        // 标签委托语义（AC2）：files 怀 currentDriver×storageOptions，扩展怀 activeSource×extraDrivers，
        // 查无结果回落原始值不空白；标签全部来自数据——核心不硬编码任何厂商名
        $this->assertStringContainsString('activeSourceLabel()', $footer, '必须有 activeSourceLabel computed');
        $this->assertStringContainsString(
            'storageOptions.find(item => item.value === current)',
            $footer,
            'files 态必须按 currentDriver 查 storageOptions 取驱动名'
        );
        $this->assertStringContainsString('return option ? option.label : current', $footer, 'files 态查无驱动必须回落原始值不空白');
        $this->assertStringContainsString(
            '(this.extraDrivers || []).find(item => item.key === this.activeSource)',
            $footer,
            '扩展态必须按 activeSource 查 extraDrivers 取注册名'
        );
        $this->assertStringContainsString('return driver ? driver.label : this.activeSource', $footer, '扩展态查无必须回落显示 key 不空白');
    }

    #[Test]
    public function it_gates_context_menu_delete_behind_driver_capability(): void
    {
        // panel#20：右键菜单删除按能力收口——扩展源仅当驱动句柄含 delete 函数才渲染
        // 删除项；重命名/移动/复制仍仅 files 源。旧版无守卫：扩展源的删除打到核心
        // 本地端点（MediaService 对不存在文件无条件成功）→ 假「删除成功」提示 +
        // 同名本地文件误删隐患（prod 实锤假成功，VOD tab 实测复现）。
        $content = (string) file_get_contents(__DIR__.'/../../resources/views/media/partials/_content.blade.php');

        $this->assertStringContainsString(
            "v-if=\"activeSource === 'files' || activeDeleteHandler\"",
            $content,
            '删除菜单项必须按 delete 能力收口（files 源直通，扩展源看句柄能力）'
        );

        // 其余三项不得因 delete 能力被连带放开：moveFile/copyFile 仍仅 files；
        // renameFile 自 panel#28 起按 rename 能力收口（files 直通 || activeRenameHandler）
        foreach (['moveFile', 'copyFile'] as $action) {
            $at      = strpos($content, '@click="'.$action.'"');
            $liStart = strrpos(substr($content, 0, $at), '<li');
            $liEnd   = strpos($content, '>', $at);
            $openTag = substr($content, $liStart, $liEnd - $liStart + 1);
            $this->assertStringContainsString("v-if=\"activeSource === 'files'\"", $openTag, "$action 菜单项必须仍仅 files 源可见");
            $this->assertStringNotContainsString('activeDeleteHandler', $openTag, "$action 不得因 delete 能力被放开");
        }
        $renameAt = strpos($content, '@click="renameFile"');
        $liStart  = strrpos(substr($content, 0, $renameAt), '<li');
        $liEnd    = strpos($content, '>', $renameAt);
        $openTag  = substr($content, $liStart, $liEnd - $liStart + 1);
        $this->assertStringContainsString("v-if=\"activeSource === 'files' || activeRenameHandler\"", $openTag, 'renameFile 自 panel#28 起按 rename 能力收口');
        $this->assertStringNotContainsString('activeDeleteHandler', $openTag, 'renameFile 不得因 delete 能力被放开');
    }

    #[Test]
    public function it_delegates_extension_delete_to_driver_handler_with_hooks(): void
    {
        // panel#20：扩展态删除整单委托 handler.delete([file], {done, fail})——确认弹窗
        // 与端点调用归驱动（厂商语义：云端一并删除且不可恢复的明确告知），核心不弹
        // 通用确认、不走 media/files 本地端点；判定与菜单同一来源（activeDeleteHandler
        // computed），防「菜单出现但点击落旧路径」中间态。
        $footer = (string) file_get_contents(__DIR__.'/../../resources/views/media/partials/_footer.blade.php');

        $this->assertStringContainsString('activeDeleteHandler()', $footer, '必须有删除能力 computed（菜单与委托同一来源）');
        $this->assertStringContainsString("typeof handler.delete === 'function'", $footer, 'delete 能力必须是函数判定（属性存在但非函数不算）');
        $this->assertStringContainsString('handler.delete([file]', $footer, '扩展态单删必须委托 handler.delete 并传资产对象数组');
        $this->assertStringContainsString('done: () =>', $footer, '委托 hooks 必须带 done（刷新列表）');

        // 扩展分支必须先于核心确认弹窗 return（不弹通用确认、不走本地端点）
        $delAt = strpos($footer, 'handler.delete([file]');
        $this->assertNotFalse($delAt, '删除委托分支定位失败');
        $confirmAt = strpos($footer, 'delete_file_confirm');
        $this->assertNotFalse($confirmAt, 'files 源删除确认弹窗必须保留');
        $this->assertLessThan($confirmAt, $delAt, '扩展删除委托分支必须先于 files 通用确认（扩展分支 return，不落核心路径）');
    }

    #[Test]
    public function it_updates_files_only_gate_count_for_delete_capability(): void
    {
        // panel#20 回归锚：files-only 守卫从五道变六道（新增删除委托一道）。
        // 与 it_never_falls_back_to_files_source_when_driver_script_is_missing 的计数
        // 断言同源——本票把 5 更新为 6 并在此留痕（规格变更：扩展源删除成为第六道闸）。
        // panel#28 再更新为 9：目录重命名/目录删除/文件重命名三道新闸。
        $footer = (string) file_get_contents(__DIR__.'/../../resources/views/media/partials/_footer.blade.php');

        $this->assertSame(
            9,
            substr_count($footer, "activeSource !== 'files'"),
            'files-only 语义九道闸：原六道（panel#20 时点）+ 目录重命名/目录删除/文件重命名三道（panel#28）'
        );
    }

    #[Test]
    public function it_documents_delete_capability_in_driver_contract(): void
    {
        // panel#20 AC4：契约文档同步——驱动可声明 delete(files, hooks) 能力
        $event = (string) file_get_contents(__DIR__.'/../../src/Events/MediaDriversCollecting.php');

        $this->assertStringContainsString('delete(files, hooks)', $event, '契约 docblock 必须声明 delete 能力行');
    }

    #[Test]
    public function it_never_mentions_vendor_specific_names_in_core_media_files(): void
    {
        // 边界：核心媒体文件不出现任何 vod/course 字样（扩展点厂商无关）
        $paths = [
            __DIR__.'/../../src/Controllers/MediaController.php',
            __DIR__.'/../../src/Events/MediaDriversCollecting.php',
            __DIR__.'/../../resources/views/media/main.blade.php',
            __DIR__.'/../../resources/views/media/partials/_content.blade.php',
            __DIR__.'/../../resources/views/media/partials/_footer.blade.php',
        ];

        foreach ($paths as $path) {
            $body = strtolower((string) file_get_contents($path));
            $this->assertStringNotContainsString('vod', $body, "$path 不得出现 vod 字样");
            $this->assertStringNotContainsString('course', $body, "$path 不得出现 course 字样");
        }
    }

    #[Test]
    public function it_never_falls_back_to_files_source_when_driver_script_is_missing(): void
    {
        // 驱动 tab 已选中但驱动脚本没注册句柄（部署缺件/nginx 拦截 .js/浏览器缓存旧页）
        // → 必须响亮失败（报错 + 清空列表 / 终止上传），绝不静默回落 files 数据源：
        // 回落会把当前存储（如 COS）的文件冒充成扩展驱动资产，上传也跟着传错存储
        // （prod 实锤：driver.js 被 nginx 静态 location 拦截 404，VOD tab 列出并上传的全是 COS 文件）。
        $footer = (string) file_get_contents(__DIR__.'/../../resources/views/media/partials/_footer.blade.php');

        $this->assertStringContainsString('requireExtraDriver()', $footer, '必须有带响亮失败守卫的句柄获取方法');
        $this->assertSame(
            2,
            substr_count($footer, 'this.requireExtraDriver()'),
            'loadFiles 与 uploadFile 必须走守卫方法取句柄'
        );
        $this->assertSame(
            2,
            substr_count($footer, "!== 'files' ? this.requireExtraDriver()"),
            '守卫只能在扩展源分支取句柄——files 态无条件调用会对纯文件用户误报「脚本未加载」红 toast'
        );
        $this->assertSame(
            9,
            substr_count($footer, "activeSource !== 'files'"),
            'files-only 语义共九道闸：loadFiles/uploadFile 各「仅扩展源取句柄」+「无句柄 → 终止」四道 + 目录右键菜单一道（panel#12）+ 删除委托一道（panel#20）+ 目录重命名/目录删除/文件重命名三道（panel#28）'
        );
        $this->assertStringContainsString('driver_script_missing', $footer, '守卫报错必须走 panel/media.driver_script_missing 翻译键（宿主 lang 提供）');
    }

    #[Test]
    public function it_renders_video_card_cover_thumbnail_with_icon_fallback(): void
    {
        // panel#22：卡片契约扩展——驱动 normalize 可带 cover_url（视频封面图，通用
        // 媒体字段）。核心 video 分支有封面渲染缩略图，无封面回退现有通用图标
        // （AC2 零回归），播放按钮保留（AC3 封面与 ▶ 共存，预览能力不回退）。
        $content = (string) file_get_contents(__DIR__.'/../../resources/views/media/partials/_content.blade.php');

        $start = strpos($content, "file.mime && file.mime.startsWith('video/')");
        $this->assertNotFalse($start, 'video 分支定位失败');
        $end = strpos($content, '<template v-else>', $start);
        $this->assertNotFalse($end, 'video 分支结束定位失败');
        $branch = substr($content, $start, $end - $start);

        $this->assertStringContainsString('img v-if="file.cover_url"', $branch, '有封面必须渲染 img 缩略图');
        $this->assertStringContainsString(':src="file.cover_url"', $branch, '缩略图必须取 file.cover_url');
        $this->assertStringContainsString('v-else', $branch, '无封面必须回退现有通用图标');
        $this->assertStringContainsString('playVideo(file)', $branch, '播放按钮必须保留（封面与 ▶ 共存）');
    }

    // ================= cmspacks/panel#28 扩展态目录/文件管理能力收口 =================

    #[Test]
    public function it_gates_folder_context_menu_items_behind_declared_capabilities(): void
    {
        // panel#28 AC1/AC2/AC3：扩展态目录右键按能力收口——句柄声明 renameFolder/
        // deleteFolder 才渲染对应菜单项；无声明维持 #12 决定（菜单不出现）。
        // 移动是文件系统语义，仍仅 files 源。
        $content = (string) file_get_contents(__DIR__.'/../../resources/views/media/partials/_content.blade.php');

        foreach ([
            ['renameFolder', 'activeFolderRenameHandler'],
            ['deleteFolder', 'activeFolderDeleteHandler'],
        ] as [$action, $capability]) {
            $at = strpos($content, '@click="'.$action.'"');
            $this->assertNotFalse($at, "$action 菜单项定位失败");
            $liStart = strrpos(substr($content, 0, $at), '<li');
            $liEnd   = strpos($content, '>', $at);
            $openTag = substr($content, $liStart, $liEnd - $liStart + 1);
            $this->assertStringContainsString(
                "v-if=\"activeSource === 'files' || $capability\"",
                $openTag,
                "$action 菜单项必须按 $capability 能力收口（files 源直通，扩展源看句柄能力）"
            );
        }

        // 移动项不得被目录能力连带放开
        $moveAt  = strpos($content, '@click="moveFolder"');
        $liStart = strrpos(substr($content, 0, $moveAt), '<li');
        $liEnd   = strpos($content, '>', $moveAt);
        $openTag = substr($content, $liStart, $liEnd - $liStart + 1);
        $this->assertStringContainsString("v-if=\"activeSource === 'files'\"", $openTag, 'moveFolder 必须仍仅 files 源可见');
        $this->assertStringNotContainsString('activeFolder', $openTag, 'moveFolder 不得因目录能力被放开');
    }

    #[Test]
    public function it_hides_folder_menu_entirely_without_declared_capabilities(): void
    {
        // panel#28 AC1：句柄未声明 renameFolder/deleteFolder → 扩展态目录右键
        // 菜单不出现（维持 #12 现状）；能力判定用函数判定（属性存在但非函数不算）。
        $footer = (string) file_get_contents(__DIR__.'/../../resources/views/media/partials/_footer.blade.php');

        $start = strpos($footer, 'showFolderContextMenu(event, data, node)');
        $this->assertNotFalse($start, 'showFolderContextMenu 定位失败');
        $body = substr($footer, $start, (int) strpos($footer, 'hideFolderContextMenu()', $start) - $start);

        $this->assertStringContainsString("this.activeSource !== 'files'", $body, '扩展态必须有守卫分支');
        $this->assertStringContainsString("typeof treeHandler.renameFolder === 'function'", $body, 'renameFolder 必须函数判定');
        $this->assertStringContainsString("typeof treeHandler.deleteFolder === 'function'", $body, 'deleteFolder 必须函数判定');
    }

    #[Test]
    public function it_delegates_extension_folder_rename_to_driver_with_node_and_name(): void
    {
        // panel#28 AC3：输入弹窗仍归核心（与 files 源同一体验），端点与报错归驱动——
        // renameFolder({node, name, done, fail})，扩展分支先于本地 media/rename return。
        $footer = (string) file_get_contents(__DIR__.'/../../resources/views/media/partials/_footer.blade.php');

        $this->assertStringContainsString('activeFolderRenameHandler', $footer, '必须有目录重命名能力 computed（菜单与委托同一来源）');
        $this->assertStringContainsString('renameFolder({', $footer, '扩展态目录重命名必须委托 handler.renameFolder');
        $this->assertStringContainsString('node: folder,', $footer, '委托必须带目录节点');

        $start = strpos($footer, 'renameFolder({');
        $this->assertNotFalse($start, '目录重命名委托分支定位失败');
        $localAt = strpos($footer, "http.post('media/rename'", $start);
        $this->assertNotFalse($localAt, 'files 源本地重命名端点必须保留');
        $this->assertLessThan($localAt, $start, '扩展目录重命名分支必须先于本地 media/rename（扩展分支 return）');
    }

    #[Test]
    public function it_delegates_extension_folder_delete_to_driver_with_hooks(): void
    {
        // panel#28 AC2：扩展态目录删除整单委托 handler.deleteFolder({node, done, fail})
        // ——确认弹窗与端点归驱动（与 #20 文件删除同一先例），done 后核心收尾
        // （被删目录内视角回退父级 + 刷树）。
        $footer = (string) file_get_contents(__DIR__.'/../../resources/views/media/partials/_footer.blade.php');

        $this->assertStringContainsString('activeFolderDeleteHandler', $footer, '必须有目录删除能力 computed（菜单与委托同一来源）');
        $this->assertStringContainsString('deleteFolder({', $footer, '扩展态目录删除必须委托 handler.deleteFolder');

        $delAt = strpos($footer, 'deleteFolder({');
        $this->assertNotFalse($delAt, '目录删除委托分支定位失败');
        $confirmAt = strpos($footer, 'delete_folder_confirm');
        $this->assertNotFalse($confirmAt, 'files 源目录删除确认弹窗必须保留');
        $this->assertLessThan($confirmAt, $delAt, '扩展目录删除分支必须先于 files 通用确认（扩展分支 return）');
    }

    #[Test]
    public function it_gates_detail_and_rename_menu_items_behind_file_capabilities(): void
    {
        // panel#28 AC4/AC5：文件右键「详情」不再硬绑 media_id（扩展源看 detail 能力），
        // 「重命名」不再 files 专属（扩展源看 rename 能力）；删除收口（#20）不动。
        $content = (string) file_get_contents(__DIR__.'/../../resources/views/media/partials/_content.blade.php');

        $detailAt = strpos($content, '@click="showFileDetail(contextMenu.file)"');
        $this->assertNotFalse($detailAt, '详情菜单项必须改走 showFileDetail 分流入口');
        $liStart = strrpos(substr($content, 0, $detailAt), '<li');
        $liEnd   = strpos($content, '>', $detailAt);
        $openTag = substr($content, $liStart, $liEnd - $liStart + 1);
        $this->assertStringContainsString('contextMenu.file.media_id || activeDetailHandler', $openTag, '详情项必须按 media_id || detail 能力收口');

        $renameAt = strpos($content, '@click="renameFile"');
        $this->assertNotFalse($renameAt, '重命名菜单项定位失败');
        $liStart = strrpos(substr($content, 0, $renameAt), '<li');
        $liEnd   = strpos($content, '>', $renameAt);
        $openTag = substr($content, $liStart, $liEnd - $liStart + 1);
        $this->assertStringContainsString("v-if=\"activeSource === 'files' || activeRenameHandler\"", $openTag, '重命名项必须按 rename 能力收口');
    }

    #[Test]
    public function it_renders_generic_kv_detail_drawer_for_extension_detail(): void
    {
        // panel#28 AC4：扩展源详情走通用 KV 抽屉——驱动返回 {title, rows:[{label,value}]}，
        // 核心只渲染不解释语义（与 media_id 抽屉完全独立的通道，厂商无关）。
        $content = (string) file_get_contents(__DIR__.'/../../resources/views/media/partials/_content.blade.php');

        $this->assertStringContainsString('v-model="extDetail.visible"', $content, '必须有扩展详情通用抽屉');
        $this->assertStringContainsString('v-for="(row, idx) in extDetail.rows"', $content, '抽屉必须循环渲染驱动返回的 rows');
        $this->assertStringContainsString(':label="row.label"', $content, '行标签必须来自驱动数据');
        $this->assertStringNotContainsString('vod', strtolower($content), '抽屉不得出现厂商字样');
    }

    #[Test]
    public function it_delegates_extension_file_rename_and_detail_to_driver_hooks(): void
    {
        // panel#28 AC4/AC5：renameFile() 与详情入口的扩展分支——弹窗/端点整单归驱动
        // （与 #20 删除同一先例），done 后由核心刷新列表；详情 done 收 {title, rows}。
        $footer = (string) file_get_contents(__DIR__.'/../../resources/views/media/partials/_footer.blade.php');

        $this->assertStringContainsString('showFileDetail(file)', $footer, '必须有详情分流入口方法');
        $this->assertStringContainsString('this.showMediaDetail(file)', $footer, '本地媒体（media_id）必须走既有 showMediaDetail');
        $this->assertStringContainsString('handler.detail(file,', $footer, '扩展态详情必须委托 handler.detail 并传资产对象');
        $this->assertStringContainsString('this.extDetail.rows = ', $footer, 'done 必须填充通用 KV 抽屉数据');
        $this->assertStringContainsString('activeDetailHandler', $footer, '必须有详情能力 computed（菜单与委托同一来源）');

        $this->assertStringContainsString('handler.rename(file,', $footer, '扩展态文件重命名必须委托 handler.rename 并传资产对象');
        $start = strpos($footer, 'handler.rename(file,');
        $this->assertNotFalse($start, '文件重命名委托分支定位失败');
        $dialogAt = strpos($footer, 'this.renameDialog.visible = true', $start);
        $this->assertNotFalse($dialogAt, 'files 源重命名弹窗必须保留');
        $this->assertLessThan($dialogAt, $start, '扩展文件重命名分支必须先于核心重命名弹窗（扩展分支 return）');
    }

    #[Test]
    public function it_updates_files_only_gate_count_for_folder_file_capabilities(): void
    {
        // panel#28 回归锚：files-only 守卫从六道变九道（目录重命名/目录删除/文件重命名
        // 三道新闸；详情分流走 media_id 判定不占闸）。与 #20 的计数留痕同源。
        $footer = (string) file_get_contents(__DIR__.'/../../resources/views/media/partials/_footer.blade.php');

        $this->assertSame(
            9,
            substr_count($footer, "activeSource !== 'files'"),
            'files-only 语义九道闸：六道（panel#20 时点） + 目录重命名/目录删除/文件重命名三道（panel#28）'
        );
    }

    #[Test]
    public function it_documents_folder_and_file_capabilities_in_driver_contract(): void
    {
        // panel#28：契约文档同步——驱动可声明目录管理（deleteFolder/renameFolder）
        // 与文件详情/重命名（detail/rename）能力
        $event = (string) file_get_contents(__DIR__.'/../../src/Events/MediaDriversCollecting.php');

        $this->assertStringContainsString('deleteFolder({node, done, fail})', $event, '契约 docblock 必须声明 deleteFolder 能力行');
        $this->assertStringContainsString('renameFolder({node, name, done, fail})', $event, '契约 docblock 必须声明 renameFolder 能力行');
        $this->assertStringContainsString('detail(file, hooks)', $event, '契约 docblock 必须声明 detail 能力行');
        $this->assertStringContainsString('rename(file, hooks)', $event, '契约 docblock 必须声明 rename 能力行');
    }
}
