<?php

/**
 * Copyright (c) Since 2026 InnoCMS - All Rights Reserved
 *
 * @link       https://www.innocms.com
 * @author     InnoCMS <team@innoshop.com>
 * @license    https://opensource.org/licenses/OSL-3.0 Open Software License (OSL 3.0)
 */

namespace InnoCMS\Panel\Events;

/**
 * 媒体库扩展驱动收集事件（cmspacks/panel#3）。
 *
 * MediaController::getMediaData() 每次构建媒体页配置时派发；插件在 Boot 里
 * Event::listen(媒体驱动收集) 塞入自己的驱动注册项，核心据此为媒体库渲染
 * 额外的来源 tab 并加载驱动 JS。核心不认识任何具体厂商——本事件是唯一的
 * 注册通道，厂商语义（列表/上传/选中归一）全部由驱动 JS 自带实现，契约：
 *
 *   window.mediaExtraDrivers[key] = {
 *     list(params),                 // params: {page, per_page, type, folder} → {items, total}
 *     upload(opts),                 // opts: {folder, done(), fail(err)}——核心单对象调用（#12 起定形）
 *     normalize(file),              // 选中回传前的归一（扩展字段原样透传给 picker 回调）
 *     tree(params),                 // 树能力驱动（#12）：{type} 初始化 | {parent} 懒加载 → 节点数组
 *     createFolder(opts),           // 树能力驱动（#12）：{parent_id, name}
 *     delete(files, hooks),         // 删除能力驱动（#20）：files 为资产对象数组、hooks 为
 *                                   //   {done(), fail(err)}。核心右键删除在扩展态仅当句柄含
 *                                   //   delete 函数才放开入口并整单委托（确认弹窗与端点调用
 *                                   //   归驱动，核心不走本地 media/files——无能力驱动不出现删除入口）
 *     deleteFolder({node, done, fail}),   // 目录删除（#28）：确认弹窗与端点归驱动，done 后
 *                                         //   核心收尾（被删目录内视角回退父级 + 刷树）
 *     renameFolder({node, name, done, fail}), // 目录重命名（#28）：输入弹窗归核心，端点与报错归驱动
 *     detail(file, hooks),          // 详情能力（#28）：done({title, rows:[{label, value}]})——
 *                                   //   核心开通用 KV 抽屉渲染，语义归驱动
 *     rename(file, hooks),          // 文件重命名能力（#28）：弹窗/端点整单归驱动，done 后核心刷列表
 *   }
 *
 * 有 tree 能力的驱动（句柄含 tree 函数）核心开放左树/新建文件夹，目录语境
 * （folder/currentFolder.path）在 list/upload/createFolder 间透传；无 tree 的
 * 驱动维持平铺形态（panel#9 起来源切换唯一入口 = 存储配置弹窗卡片）。
 *
 * 驱动可声明适用语境（contexts，如 ['video']）：核心壳在打开媒体库且当前
 * type 命中时默认选中该 tab（句柄已注册才切，防脚本未加载误切死 tab）。
 * 缺省 [] = 不参与语境自动选中，行为与旧版完全一致。
 * 同 key 后注册覆盖先注册（幂等重启安全）；drivers() 按首次注册顺序输出。
 *
 * 源回放优先级 = 记忆 > 语境 > 兜底 files（panel#24）：用户在存储配置弹窗
 * 显式确认过的源按类型持久于 localStorage（media_last_source_<type>），下次
 * 打开同语境优先回放；语境默认仅在无有效记忆时生效，自动解析永不回写记忆。
 */
class MediaDriversCollecting
{
    /** @var array<string, array{key: string, label: string, js_url: string, contexts: array<int, string>}> */
    private array $drivers = [];

    /**
     * 注册一个扩展驱动（同 key 覆盖）。
     *
     * @param  array<int, string>  $contexts  适用语境（媒体库 fileType 白名单，如 ['video']）；
     *                                        缺省 [] = 不参与语境自动选中（老注册方零改动兼容）
     */
    public function addDriver(string $key, string $label, string $jsUrl, array $contexts = []): static
    {
        $this->drivers[$key] = [
            'key'      => $key,
            'label'    => $label,
            'js_url'   => $jsUrl,
            'contexts' => array_values($contexts),
        ];

        return $this;
    }

    /**
     * 已注册驱动（按首次注册顺序）。
     *
     * @return array<int, array{key: string, label: string, js_url: string, contexts: array<int, string>}>
     */
    public function drivers(): array
    {
        return array_values($this->drivers);
    }
}
