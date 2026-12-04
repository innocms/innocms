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
 * Panel header 条目收集事件——后台 header 右侧的通用扩展点。
 *
 * panel 是传统 MPA，核心页面（商品/文章/课时…）渲染时不经过任何插件视图，
 * blade @stack 对这些页面无效。插件想往全后台 header（语言切换/账号那栏）挂
 * 条目（如全局转码进度按钮），监听本事件并 addItem 注册条目视图即可：
 *
 *   Event::listen(HeaderItemsCollecting::class, function (HeaderItemsCollecting $collecting) {
 *       $collecting->addItem('my-plugin::header.item', ['some' => 'data']);
 *   });
 *
 * 条目是视图名（partial），不是裸 HTML——防注入、可测试；条目视图自己负责
 * 各自的样式/脚本/权限判断。无监听时 items() 为空数组，header 渲染零差异。
 */
class HeaderItemsCollecting
{
    /**
     * 收集到的条目列表（按 addItem 顺序）。
     */
    private array $items = [];

    /**
     * 添加一个 header 条目视图。
     *
     * @param  string  $view  视图名（支持 :: 命名空间，如 'my-plugin::header.item'）
     * @param  array<string, mixed>  $data  传给 @include 的数据
     */
    public function addItem(string $view, array $data = []): static
    {
        $this->items[] = ['view' => $view, 'data' => $data];

        return $this;
    }

    /**
     * 获取收集到的全部条目（按添加顺序）。
     *
     * @return array<int, array{view: string, data: array<string, mixed>}>
     */
    public function items(): array
    {
        return array_values($this->items);
    }
}
