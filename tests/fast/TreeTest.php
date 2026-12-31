<?php

declare(strict_types=1);

namespace tests;

use fast\Tree;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\TestDox;
use ReflectionMethod;
use tests\support\TestCase;
use think\Config;

function fast_tree_fixture(): Tree
{
    $rows = [
        [
            'id' => 1, 'pid' => 0, 'name' => 'Root <R>', 'title' => 'Root Title', 'url' => '/root',
            'icon' => 'fa fa-root', 'extend' => 'data-ext="1"', 'menuclass' => 'root-class',
            'menutabs' => 'tabs-root', 'badge' => '',
        ],
        [
            'id' => 2, 'pid' => 1, 'name' => 'Child <A>', 'title' => 'Title <A>', 'url' => '/child/a',
            'icon' => 'fa fa-a', 'extend' => 'data-ext="a"', 'menuclass' => 'mc-a', 'badge' => '',
        ],
        [
            'id' => 3, 'pid' => 1, 'name' => 'Child B', 'title' => 'Child B', 'url' => '/child/b',
            'icon' => 'fa fa-b', 'badge' => 'new',
        ],
        [
            'id' => 4, 'pid' => 2, 'name' => 'Grand A1', 'title' => 'Grand A1', 'url' => '/a/a1',
            'icon' => 'fa fa-a1', 'menuclass' => 'mc-a1', 'badge' => '',
        ],
        [
            'id' => 5, 'pid' => 2, 'name' => 'Grand A2', 'title' => 'Grand A2', 'url' => '/a/a2?foo=1',
            'icon' => 'fa fa-a2', 'badge' => '5',
        ],
        [
            'id' => 6, 'pid' => 3, 'name' => 'Grand B1', 'title' => 'Grand B1', 'url' => '/b/b1?ref=abc',
            'icon' => 'fa fa-b1', 'badge' => '',
        ],
        [
            'id' => 7, 'pid' => 0, 'name' => 'Second Root', 'title' => 'Second Root',
            'url' => 'https://example.com/x', 'icon' => 'fa fa-2',
        ],
        ['id' => 8, 'pid' => 1, 'name' => 'No URL', 'title' => 'No URL', 'url' => ''],
    ];
    $defaults = [
        'title' => '', 'url' => '', 'icon' => '', 'extend' => '',
        'menuclass' => '', 'menutabs' => '', 'badge' => '',
    ];
    foreach ($rows as &$row) {
        $row += $defaults;
    }
    unset($row);
    $tree = new Tree();
    $tree->init($rows);
    return $tree;
}

/**
 * fast\Tree 测试套件
 */
final class TreeTest extends TestCase
{
    #[TestDox('init 建索引、缺省 pid、重复 ID 与重新初始化')]
    public function test001(): void
    {
        $tree = new Tree();
        $tree->init([
            ['id' => 1, 'name' => 'NoPid'],
            ['id' => 2, 'pid' => 0, 'name' => 'Two'],
            ['id' => 2, 'pid' => 0, 'name' => 'Duplicate'],
            ['name' => 'NoId'],
            'not-an-array',
            ['id' => 0, 'pid' => 0, 'name' => 'Zero'],
        ]);

        $rootChildren = $tree->getChild(0);
        Assert::assertSame([1, 2, 0], array_keys($rootChildren));
        Assert::assertSame('Two', $rootChildren[2]['name'], '重复 ID 保留首次出现的数据');
        Assert::assertSame([1, 2], array_column($tree->getChildren(0), 'id'));
        Assert::assertSame([0, 1, 2], array_column($tree->getChildren(0, true), 'id'));
        Assert::assertSame([], $tree->getChild(999));

        // 重新 init 清空旧索引
        $tree->init([['id' => 9, 'pid' => 0, 'name' => 'Nine']]);
        Assert::assertSame([9], array_keys($tree->getChild(0)));
        Assert::assertSame([], $tree->getChild(1));
    }

    #[TestDox('getChild/getChildren/getChildrenIds 顺序与 withself')]
    public function test002(): void
    {
        $tree = fast_tree_fixture();

        Assert::assertSame([2, 4, 5, 3, 6, 8], array_column($tree->getChildren(1), 'id'));
        Assert::assertSame([1, 2, 4, 5, 3, 6, 8], array_column($tree->getChildren(1, true), 'id'));
        Assert::assertSame([4, 5], array_column($tree->getChildren(2), 'id'));
        Assert::assertSame([2, 4, 5], array_column($tree->getChildren(2, true), 'id'));
        Assert::assertSame([], $tree->getChildren(4));
        Assert::assertSame([], $tree->getChildren(999));

        Assert::assertSame([4, 5], $tree->getChildrenIds(2));
        Assert::assertSame([2, 4, 5], $tree->getChildrenIds(2, true));
        Assert::assertSame([], $tree->getChildrenIds(4));
        Assert::assertSame([2, 4, 5, 3, 6, 8], $tree->getChildrenIds(1));
    }

    #[TestDox('getParent/getParents/getParentsIds')]
    public function test003(): void
    {
        $tree = fast_tree_fixture();

        Assert::assertSame([2], array_column($tree->getParent(4), 'id'));
        Assert::assertSame([], $tree->getParent(1));
        Assert::assertSame([], $tree->getParent(999));

        Assert::assertSame([1, 2], array_column($tree->getParents(4), 'id'));
        Assert::assertSame([1, 2, 4], array_column($tree->getParents(4, true), 'id'));
        Assert::assertSame([], $tree->getParents(1));
        Assert::assertSame([1], array_column($tree->getParents(1, true), 'id'));
        Assert::assertSame([], $tree->getParents(999));
        Assert::assertSame([], $tree->getParents(999, true));

        Assert::assertSame([1, 2], $tree->getParentsIds(4));
        Assert::assertSame([1, 2, 4], $tree->getParentsIds(4, true));
        Assert::assertSame([], $tree->getParentsIds(999));
    }

    #[TestDox('getTree 选项树：选中/禁用/转义/前缀/顶级模板')]
    public function test004(): void
    {
        $tree = fast_tree_fixture();
        $html = $tree->getTree(0, '<option value="@id" @selected @disabled>@spacer@name</option>', '4', '3');

        Assert::assertSame(8, substr_count($html, '<option'), '应输出全部 8 个节点');
        Assert::assertStringContainsString('value="4" selected', $html);
        Assert::assertMatchesRegularExpression('/value="3"[^>]*disabled/', $html);
        Assert::assertStringContainsString('Root &lt;R&gt;', $html);
        Assert::assertStringContainsString('Child &lt;A&gt;', $html);
        Assert::assertStringNotContainsString('<R>', $html);
        Assert::assertStringNotContainsString('<A>', $html);
        Assert::assertStringContainsString('&nbsp;', $html, '子节点应包含缩进前缀');

        // 选中 0 与空前缀（默认情况下 0 不选中任何节点）
        $html0 = $tree->getTree(0, '<option value="@id" selected="@selected">@name</option>', '0');
        Assert::assertStringNotContainsString('selected="selected"', $html0);

        // toptpl：pid=0 或有子节点的节点使用 toptpl
        $topHtml = $tree->getTree(
            0,
            '<leaf id="@id">@name</leaf>',
            '',
            '',
            '',
            '<top id="@id">@name</top>'
        );
        Assert::assertStringContainsString('<top id="1">Root &lt;R&gt;</top>', $topHtml);
        Assert::assertStringContainsString('<top id="2">Child &lt;A&gt;</top>', $topHtml);
        Assert::assertStringContainsString('<top id="7">Second Root</top>', $topHtml);
        Assert::assertStringContainsString('<leaf id="4">Grand A1</leaf>', $topHtml);
        Assert::assertStringContainsString('<leaf id="8">No URL</leaf>', $topHtml);
        Assert::assertStringNotContainsString('<top id="4">', $topHtml);
    }

    #[TestDox('getTreeUl 嵌套结构、选中与禁用')]
    public function test005(): void
    {
        $tree = fast_tree_fixture();
        $html = $tree->getTreeUl(
            0,
            '<li data-id="@id" @selected @disabled>@name@childlist</li>',
            '4',
            '3',
            'ul',
            'class="tree"'
        );

        Assert::assertStringContainsString('<li data-id="1"  >Root &lt;R&gt;<ul class="tree">', $html);
        Assert::assertStringContainsString('<li data-id="4" selected >Grand A1</li>', $html);
        Assert::assertMatchesRegularExpression('/<li data-id="3"[^>]*disabled[^>]*>Child B/', $html);
        Assert::assertStringContainsString('<ul class="tree">', $html);
        Assert::assertStringContainsString('Grand B1', $html);
        Assert::assertStringNotContainsString('<R>', $html);
    }

    #[TestDox('getTreeMenu 菜单模板：选中态、treeview、链接与转义')]
    public function test006(): void
    {
        $tree = fast_tree_fixture();
        $tpl = '<li class="@class"><a @extend href="@url@addtabs" class="@menuclass" data-icon="@icon">'
            . '<span>@title</span>@caret@badge</a>@childlist</li>';

        $html = $tree->getTreeMenu(0, $tpl, '4', '3');

        // 原始 HTML 属性保留
        Assert::assertStringContainsString('data-ext="1"', $html);
        Assert::assertStringContainsString('class="root-class"', $html);
        Assert::assertStringContainsString('data-icon="fa fa-root"', $html);
        // 普通字段转义
        Assert::assertStringContainsString('<span>Title &lt;A&gt;</span>', $html);
        Assert::assertStringNotContainsString('Title <A>', $html);

        // 选中节点与父级 treeview-open/active
        Assert::assertStringContainsString('<li class="active"><a', $html);
        Assert::assertMatchesRegularExpression('/class="treeview treeview-open active"/', $html);
        Assert::assertStringContainsString('href="/a/a1?ref=addtabs"', $html);
        Assert::assertStringContainsString('href="/a/a2?foo=1&ref=addtabs"', $html);
        Assert::assertStringContainsString('href="/b/b1?ref=abc"', $html);
        Assert::assertStringContainsString('href="javascript:;"', $html);
        Assert::assertStringContainsString('href="https://example.com/x"', $html);

        // 禁用节点
        Assert::assertMatchesRegularExpression('/<li class="disabled treeview"/', $html);

        // 有子菜单且无 badge 的节点显示 caret
        Assert::assertStringContainsString('<i class="fa fa-angle-left"></i>', $html);

        // 选中 4 时节点 4 自身只有 active，不带 treeview
        Assert::assertStringContainsString('<li class="active"><a  href="/a/a1?ref=addtabs"', $html);

        // badge 非空时不显示 caret（节点 3 有 badge="new"）
        $tplBadge = '<li class="@class"><a href="@url">@title</a>@caret@badge@childlist</li>';
        $badgeHtml = $tree->getTreeMenu(0, $tplBadge);
        Assert::assertStringContainsString('new', $badgeHtml);
        Assert::assertSame(2, substr_count($badgeHtml, 'fa-angle-left'), '仅有子节点且无 badge 的节点显示 caret（节点 1、2）');
    }

    #[TestDox('getTreeMenu 链接规则与 show_submenu 配置')]
    public function test007(): void
    {
        $tree = new Tree();
        $tree->init([
            ['id' => 10, 'pid' => 0, 'name' => 'LeafA', 'title' => 'LeafA', 'url' => '/x', 'badge' => ''],
            ['id' => 11, 'pid' => 0, 'name' => 'LeafB', 'title' => 'LeafB', 'url' => '/x?foo=1', 'badge' => ''],
            ['id' => 12, 'pid' => 0, 'name' => 'LeafC', 'title' => 'LeafC', 'url' => '/x?ref=abc', 'badge' => ''],
            ['id' => 13, 'pid' => 0, 'name' => 'LeafD', 'title' => 'LeafD', 'url' => 'https://e.com', 'badge' => ''],
            ['id' => 14, 'pid' => 0, 'name' => 'LeafE', 'title' => 'LeafE', 'url' => '', 'badge' => ''],
            ['id' => 15, 'pid' => 0, 'name' => 'Parent', 'title' => 'Parent', 'url' => '/parent', 'badge' => ''],
            ['id' => 16, 'pid' => 15, 'name' => 'Child', 'title' => 'Child', 'url' => '/child', 'badge' => 'hot'],
            [
                'id' => 17, 'pid' => 0, 'name' => 'ParentBadge', 'title' => 'ParentBadge',
                'url' => '/parent2', 'badge' => 'b',
            ],
            ['id' => 18, 'pid' => 17, 'name' => 'Child2', 'title' => 'Child2', 'url' => '/child2', 'badge' => ''],
        ]);

        $tpl = '<li class="@class"><a href="@url@addtabs">@title</a>@caret@childlist</li>';
        $html = $tree->getTreeMenu(0, $tpl);

        Assert::assertStringContainsString('href="/x?ref=addtabs"', $html);
        Assert::assertStringContainsString('href="/x?foo=1&ref=addtabs"', $html);
        Assert::assertStringContainsString('href="/x?ref=abc"', $html);
        Assert::assertStringContainsString('href="https://e.com"', $html);
        Assert::assertStringContainsString('href="javascript:;"', $html);
        Assert::assertSame(1, substr_count($html, 'fa-angle-left'), '只有 Parent 节点（用户菜单无 badge）显示 caret');

        // 开启 show_submenu：所有有子节点的菜单都带 treeview-open（未选中时不含 active）
        $origConfig = Config::get('fastadmin');
        try {
            $config = is_array($origConfig) ? $origConfig : [];
            $config['show_submenu'] = true;
            Config::set('fastadmin', $config);

            $html2 = $tree->getTreeMenu(0, $tpl);
            Assert::assertStringContainsString('class="treeview treeview-open"', $html2);
            Assert::assertStringNotContainsString('active', $html2);
        } finally {
            Config::set('fastadmin', $origConfig);
        }
    }

    #[TestDox('getTreeArray 与 getTreeList 嵌套转扁平')]
    public function test008(): void
    {
        $tree = fast_tree_fixture();

        $nested = $tree->getTreeArray(0);
        Assert::assertSame([1, 7], array_column($nested, 'id'));
        Assert::assertSame([2, 3, 8], array_column($nested[0]['childlist'], 'id'));
        Assert::assertSame([4, 5], array_column($nested[0]['childlist'][0]['childlist'], 'id'));
        Assert::assertSame([6], array_column($nested[0]['childlist'][1]['childlist'], 'id'));
        Assert::assertSame('', $nested[0]['spacer']);
        Assert::assertSame('', $nested[1]['spacer']);
        Assert::assertStringContainsString('&nbsp;', $nested[0]['childlist'][0]['spacer']);

        $flat = $tree->getTreeList($nested, 'name');
        Assert::assertSame([1, 2, 4, 5, 3, 6, 8, 7], array_column($flat, 'id'));
        Assert::assertFalse(array_key_exists('childlist', $flat[0]));
        Assert::assertSame(1, $flat[0]['haschild']);
        Assert::assertSame(0, $flat[2]['haschild']);
        Assert::assertStringContainsString('Grand A1', $flat[2]['name']);
        Assert::assertStringContainsString('&nbsp;', $flat[2]['name']);
        Assert::assertSame(' Root <R>', $flat[0]['name']);
        Assert::assertSame(0, $flat[7]['haschild']);
    }

    #[TestDox('getTreeArrayList 扁平化层级与自引用根节点')]
    public function test009(): void
    {
        $tree = fast_tree_fixture();
        $flat = $tree->getTreeArrayList(0);

        Assert::assertSame([1, 2, 4, 5, 3, 6, 8, 7], array_column($flat, 'id'));
        Assert::assertSame([0, 1, 2, 2, 1, 2, 1, 0], array_column($flat, 'level'));
        Assert::assertSame([1, 1, 0, 0, 1, 0, 0, 0], array_column($flat, 'haschild'));
        Assert::assertFalse(array_key_exists('children', $flat[0]));

        // 环与自引用节点
        $cyclic = new Tree();
        $cyclic->init([
            ['id' => 1, 'pid' => 2, 'name' => 'A'],
            ['id' => 2, 'pid' => 1, 'name' => 'B'],
            ['id' => 3, 'pid' => 3, 'name' => 'Self'],
            ['id' => 4, 'pid' => 3, 'name' => 'ChildOfSelf'],
        ]);
        $flatCyclic = $cyclic->getTreeArrayList(0);
        Assert::assertSame([3, 4], array_column($flatCyclic, 'id'));
        Assert::assertSame([0, 1], array_column($flatCyclic, 'level'));

        $onlyCycle = new Tree();
        $onlyCycle->init([
            ['id' => 1, 'pid' => 2, 'name' => 'A'],
            ['id' => 2, 'pid' => 1, 'name' => 'B'],
        ]);
        Assert::assertSame([], $onlyCycle->getTreeArrayList(0));
    }

    #[TestDox('环形数据保护：getChildren/getParents/getTree* 有限输出')]
    public function test010(): void
    {
        $tree = new Tree();
        $tree->init([
            ['id' => 1, 'pid' => 2, 'name' => 'A'],
            ['id' => 2, 'pid' => 1, 'name' => 'B'],
            ['id' => 3, 'pid' => 3, 'name' => 'Self'],
            ['id' => 4, 'pid' => 3, 'name' => 'ChildOfSelf'],
        ]);

        Assert::assertSame([2], array_column($tree->getChildren(1), 'id'));
        Assert::assertSame([1, 2], array_column($tree->getChildren(1, true), 'id'));
        Assert::assertSame([2], array_column($tree->getParents(1), 'id'));
        Assert::assertSame([2, 1], array_column($tree->getParents(1, true), 'id'));
        Assert::assertSame([], array_column($tree->getParents(3), 'id'));
        Assert::assertSame([3], array_column($tree->getParents(3, true), 'id'));
        Assert::assertSame([3, 4], array_column($tree->getChildren(3, true), 'id'));

        // 从环内节点启动也应有限
        $treeHtml = $tree->getTree(1, '<o value="@id">@name</o>');
        Assert::assertSame(1, substr_count($treeHtml, '<o '));
        Assert::assertStringContainsString('B', $treeHtml);

        $ulHtml = $tree->getTreeUl(1, '<li data-id="@id">@name@childlist</li>');
        Assert::assertSame(1, substr_count($ulHtml, '<li '));

        $menuHtml = $tree->getTreeMenu(1, '<li data-id="@id">@title@childlist</li>');
        Assert::assertSame(1, substr_count($menuHtml, '<li '));

        // 根为 0 时没有可到达节点
        Assert::assertSame('', $tree->getTree(0));
        Assert::assertSame('', $tree->getTreeUl(0, '<li>@name</li>'));
        Assert::assertSame([], $tree->getTreeArray(0));
    }

    #[TestDox('自定义 pidname/nbsp、构造配置与单例')]
    public function test011(): void
    {
        $tree = new Tree(['foo' => 'bar']);
        Assert::assertSame('bar', $tree->options['foo'] ?? null);

        $custom = new Tree();
        $custom->init([
            ['id' => 1, 'parent' => 0, 'name' => 'Top'],
            ['id' => 2, 'parent' => 1, 'name' => 'Sub'],
        ], 'parent', '--');
        Assert::assertSame('parent', $custom->pidname);
        Assert::assertSame('--', $custom->nbsp);
        Assert::assertSame([2], array_keys($custom->getChild(1)));
        Assert::assertSame([1], array_column($custom->getParent(2), 'id'));
        $html = $custom->getTree(0);
        Assert::assertStringContainsString('--', $html);
        Assert::assertStringContainsString('Sub', $html);

        Assert::assertSame(Tree::instance(), Tree::instance());
    }

    #[TestDox('normalizeIds 边界处理')]
    public function test012(): void
    {
        $tree = new Tree();
        $method = new ReflectionMethod($tree, 'normalizeIds');
        $method->setAccessible(true);

        Assert::assertSame([[], false], $method->invoke($tree, null));
        Assert::assertSame([[], false], $method->invoke($tree, ''));
        Assert::assertSame([[], false], $method->invoke($tree, false));
        Assert::assertSame([[], false], $method->invoke($tree, []));
        Assert::assertSame([['0'], true], $method->invoke($tree, '0'));
        Assert::assertSame([['1', '2'], true], $method->invoke($tree, '1,2'));
        Assert::assertSame([[0], true], $method->invoke($tree, [0]));
    }
}
