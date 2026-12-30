define(['jquery', 'bootstrap', 'backend', 'form', 'tabmanager'], function ($, undefined, Backend, Form, TabManager) {
    'use strict';

    /**
     * 创建 Cookie
     */
    function createCookie(name, value) {
        var date = new Date();
        date.setTime(date.getTime() + 365 * 86400000); // 365天
        document.cookie =
            encodeURIComponent(Config.cookie.prefix + name) +
            '=' +
            encodeURIComponent(value) +
            '; path=' +
            Config.moduleurl +
            '; expires=' +
            date.toGMTString();
    }

    /**
     * 可用皮肤列表
     */
    var SKINS = ['skin-color', 'skin-light', 'skin-black', 'skin-white'];
    var SKINS_CLASS = SKINS.join(' ');

    var Controller = {
        index: function () {
            // --- 缓存 DOM 引用 ---
            var $html = $('html');
            var $body = $('body');
            var $doc = $(document);
            var $win = $(window);
            var $sidebarMenu = $('ul.sidebar-menu');
            var $mobilenav = $('.mobilenav');
            var isMultipleNav = $body.hasClass('multiplenav');
            var sidebarExpandOnHover = localStorage.getItem('sidebarExpandOnHover') === '1';
            var sidebarWasExpanded = !$body.hasClass('sidebar-collapse');
            var subMenuCollapseOnClick = $sidebarMenu.hasClass('show-submenu')
                ? false
                : localStorage.getItem('subMenuCollapseOnClick') === '1';
            var $firstNavTabs = $('#firstnav .nav-addtabs');
            var $secondNavTabs = $('#secondnav .nav-addtabs');

            // --- TabManager 初始化 ---
            var firstTabManager = new TabManager({
                nav: $firstNavTabs,
                tabPrefix: 'con_',
                container: $('#firstnav .nav-tabs-wrapper')
            });

            var secondTabManager = new TabManager({
                nav: $secondNavTabs,
                tabPrefix: 'con_',
                container: $('#secondnav')
            });

            var mainTabManager = isMultipleNav ? secondTabManager : firstTabManager;

            // 点击二级导航自动高亮一级导航
            secondTabManager.$container.on('click fa.event.navactive', 'li > a', function () {
                var pid = $sidebarMenu
                    .find('a[addtabs=' + $(this).data('id') + ']')
                    .parents('[pid]')
                    .last()
                    .attr('pid');
                pid = pid || $(this).data('id');
                firstTabManager.$container.find('li').removeClass('active');
                firstTabManager.$container
                    .find('li a[addtabs=' + pid + ']')
                    .parent()
                    .addClass('active');
                firstTabManager.scrollToActiveTab();
                if (firstTabManager.$container.find('li a[addtabs=' + pid + ']').attr('url') !== 'javascript:;') {
                    setTimeout(function () {
                        mainTabManager.updateHistory();
                    }, 10);
                }

                //移动端导航
                $mobilenav.find('a[addtabs]').removeClass('active');
                $mobilenav
                    .find('a[addtabs=' + pid + ']')
                    .addClass('active')
                    .trigger('fa.event.mobilenavactive');
            });

            // 初始化
            firstTabManager.init();
            secondTabManager.init();

            // 只需关注主要的tab状态
            mainTabManager.initPopstate();

            // --- 窗口事件（使用防抖优化） ---
            var resizeTimer;
            $win.on('resize', function () {
                clearTimeout(resizeTimer);
                resizeTimer = setTimeout(function () {
                    firstTabManager.checkNavScroll();
                    secondTabManager.checkNavScroll();
                }, 150);
            });

            $win.on('blur', function () {
                $('[data-toggle="dropdown"]').parent().removeClass('open');
                if ($body.hasClass('sidebar-open')) {
                    $('.sidebar-toggle').trigger('click');
                }
            });

            // --- 侧边栏折叠 ---
            $('.sidebar-toggle').on('click', function (e) {
                e.preventDefault();
                // $body.toggleClass('sidebar-collapse');
                if ($(window).width() > 767) {
                    if ($body.hasClass('sidebar-collapse')) {
                        $body.removeClass('sidebar-collapse');
                    } else {
                        $body.addClass('sidebar-collapse');
                    }
                } else {
                    if ($body.hasClass('sidebar-open')) {
                        $body.removeClass('sidebar-open').removeClass('sidebar-collapse');
                    } else {
                        $body.addClass('sidebar-open');
                    }
                }
                sidebarWasExpanded = !$body.hasClass('sidebar-collapse');
            });

            // --- 使用事件委托统一管理 document 级事件 ---
            $doc
                // 双击重新加载 iframe
                .on('dblclick', '.sidebar-menu li > a', function (e) {
                    var tabId = '#' + mainTabManager.tabPrefix + $(this).attr('addtabs');
                    $(tabId + ' iframe').each(function () {
                        this.src = this.src; // 原生方式刷新，避免 jQuery 开销
                    });
                    e.stopPropagation();
                })

                // 侧边栏菜单项展开/收起
                .on('click fa.event.toggleitem', '.sidebar-menu li > a', function (e) {
                    var $this = $(this);
                    var $parentLi = $this.parent('li');
                    var $nextUl = $this.next('ul');
                    var hasChildren = $nextUl.length > 0;

                    if (
                        !hasChildren &&
                        (!$parentLi.hasClass('treeview') ||
                            (isMultipleNav && $parentLi.parent().hasClass('sidebar-menu')))
                    ) {
                        $sidebarMenu.find('li').not($this.parents('li')).removeClass('active');
                    }
                    // 当外部触发隐藏的 a 时，触发父辈 a 的事件
                    var $closestUl = $this.closest('ul.treeview-menu');
                    if (!$closestUl.is(':visible') || $closestUl.height() === 0) {
                        $closestUl.prev().trigger('click');
                    }

                    if (!hasChildren) {
                        $this.parents('li').addClass('active');
                        $this.closest('.treeview').addClass('treeview-open');
                    }
                    e.stopPropagation();
                })

                // 清除缓存
                .on('click', 'ul.wipecache li a, a.wipecache', function () {
                    $.ajax({
                        url: 'ajax/wipecache',
                        dataType: 'json',
                        data: { type: $(this).data('type') },
                        cache: false,
                        success: function (ret) {
                            if (!ret || !ret.hasOwnProperty('code')) {
                                Toastr.error(__('Unknown data format'));
                                return;
                            }
                            var msg = ret.msg || '';
                            if (ret.code === 1) {
                                Toastr.success(msg || __('Wipe cache completed'));
                            } else {
                                Toastr.error(msg || __('Wipe cache failed'));
                            }
                        },
                        error: function () {
                            Toastr.error(__('Network error'));
                        }
                    });
                })

                // 全屏切换
                .on('click', '[data-toggle="fullscreen"]', function () {
                    var doc = document.documentElement;
                    if ($body.hasClass('full-screen')) {
                        $body.removeClass('full-screen');
                        var exit =
                            document.exitFullscreen || document.mozCancelFullScreen || document.webkitExitFullscreen;
                        exit && exit.call(document);
                    } else {
                        $body.addClass('full-screen');
                        var request =
                            doc.requestFullscreen ||
                            doc.mozRequestFullScreen ||
                            doc.webkitRequestFullscreen ||
                            doc.msRequestFullscreen;
                        request && request.call(doc);
                    }
                })

                // 全局菜单点击 - addtabs
                .on('click', 'a[addtabs]', function () {
                    var $this = $(this);
                    if (subMenuCollapseOnClick && $(this).closest('.sidebar-menu').length > 0) {
                        $('.sidebar-menu li.treeview-open').not($(this).parents('li')).removeClass('treeview-open');
                    }
                    var menuItem = {
                        id: $this.attr('addtabs'),
                        title: $this.find('span:first').text(),
                        icon: $this.find('i').attr('class'),
                        url: $this.attr('url')
                    };
                    if ($this.next('ul').length) {
                        $this.parent().toggleClass('treeview-open');
                    } else if ($('[data-config="simplenav"]').prop('checked')) {
                        mainTabManager.updateHistory(menuItem);
                        var url = $this.attr('url');
                        if (url.indexOf('addtabs=') === -1) {
                            url += (url.indexOf('?') !== -1 ? '&' : '?') + 'addtabs=1';
                        }
                        $('iframe:first', mainTabManager.$contentWrapper)
                            .each(function () {
                                this.src = url;
                            })
                            .parent()
                            .attr('id', mainTabManager.getTabId(menuItem.id));
                    } else if ($this.attr('url') && !$this.attr('url').match(/^javascript:/)) {
                        mainTabManager.add(menuItem);
                    }
                    return false;
                })

                // 侧边栏折叠切换（带 cookie 保存）
                .on('click', '.sidebar-toggle', function () {
                    setTimeout(function () {
                        var collapsed = $body.hasClass('sidebar-collapse') ? 1 : 0;
                        $win.trigger('resize');
                        createCookie('sidebar_collapse', collapsed);
                    }, 0);
                })

                // 简洁菜单切换
                .on('click', '[data-config="simplenav"]', function () {
                    createCookie('simplenav', $(this).prop('checked') ? 1 : 0);
                    if ($('[data-config="multiplenav"]').prop('checked')) {
                        createCookie('multiplenav', 0);
                    }
                    location.reload();
                })

                // 多级菜单切换
                .on('click', '[data-config="multiplenav"]', function () {
                    createCookie('multiplenav', $(this).prop('checked') ? 1 : 0);
                    if ($('[data-config="simplenav"]').prop('checked')) {
                        createCookie('simplenav', 0);
                    }
                    location.reload();
                })

                // 多选项卡切换
                .on('click', '[data-config="multipletab"]', function () {
                    var checked = $(this).prop('checked') ? 1 : 0;
                    $body.toggleClass('multipletab', !!checked);
                    createCookie('multipletab', checked);
                })

                // 侧边栏悬停展开
                .on('mouseenter mouseleave', '.main-sidebar', function (e) {
                    if (!sidebarExpandOnHover) return;
                    if (e.type === 'mouseenter') {
                        sidebarWasExpanded = !$body.hasClass('sidebar-collapse');
                        $body.removeClass('sidebar-collapse');
                    } else if (!sidebarWasExpanded) {
                        $body.addClass('sidebar-collapse');
                    }
                })

                .on('mouseenter mouseleave', '.sidebar-menu > li.treeview', function (e) {
                    if (e.type === 'mouseenter') {
                        if ($('> ul.treeview-menu', this)[0].getBoundingClientRect().bottom > $win.height()) {
                            $(this).addClass('treeview-fixed');
                        }
                    } else {
                        $(this).removeClass('treeview-fixed');
                    }
                });

            // --- 搜索功能 ---
            var $searchResult = $('.menuresult');
            var $searchForm = $('form.sidebar-form');

            $searchForm
                .on('blur', 'input[name=q]', function () {
                    $searchResult.addClass('hidden');
                })
                .on('focus', 'input[name=q]', function () {
                    if ($searchResult.children('a').length > 0) {
                        $searchResult.removeClass('hidden');
                    }
                })
                .on('keyup', 'input[name=q]', function () {
                    var val = $.trim($(this).val());
                    var html = [];

                    if (val) {
                        $sidebarMenu
                            .find('li a[addtabs]')
                            .not('[href^="javascript:;"]')
                            .each(function () {
                                var $link = $(this);
                                var text = $link.find('span:first').text();
                                if (
                                    text.indexOf(val) > -1 ||
                                    $link.attr('py').indexOf(val) > -1 ||
                                    $link.attr('pinyin').indexOf(val) > -1
                                ) {
                                    html.push(
                                        '<a data-url="' +
                                            ($link.attr('url') || $link.attr('href')) +
                                            '" href="javascript:;">' +
                                            text +
                                            '</a>'
                                    );
                                    return html.length < 100; // false 时停止遍历
                                }
                            });
                    }

                    $searchResult.html(html.join('')).toggleClass('hide', !html.length);
                })
                .on('mousedown click', '.menuresult a[data-url]', function () {
                    Backend.api.addtabs($(this).data('url'));
                });

            // --- 刷新菜单 ---
            $sidebarMenu.on('refresh', function () {
                const activeTab = mainTabManager.$nav.find('li.active');
                console.log(activeTab);
                Fast.api.ajax(
                    {
                        url: 'index/index',
                        data: { action: 'refreshmenu' },
                        loading: false
                    },
                    function (data) {
                        $sidebarMenu.find('li:not([data-rel="external"])').remove();
                        $sidebarMenu.prepend(data.menulist);
                        if (isMultipleNav) {
                            $firstNavTabs.html(data.navlist);
                        }
                        activeTab.find('>a[data-id]').trigger('click');
                        return false;
                    },
                    function () {
                        return false;
                    }
                );
            });

            // --- 顶部菜单点击 ---
            mainTabManager.$nav.on('click', '[data-id]', function () {
                $doc.find('a[addtabs="' + $(this).data('id') + '"]').trigger('click');
                // mainTabManager.refreshIframe($(this).data('id'));
            });

            // --- 多级导航特有逻辑 ---
            if (isMultipleNav) {
                $firstNavTabs.on('click', 'li a', function () {
                    var $this = $(this);
                    $firstNavTabs.find('li').removeClass('active');
                    $this.closest('li').addClass('active');

                    var $allPidItems = $sidebarMenu.children('li[pid]');
                    $allPidItems.addClass('hidden');

                    if ($this.attr('url') === 'javascript:;') {
                        var pid = $this.attr('addtabs');
                        var $sonList = $allPidItems.filter('[pid="' + pid + '"]');
                        $sonList.removeClass('hidden');

                        // 查找 $sonList 本身及其所有后代中，a[url] 不等于 "javascript:;" 的 li
                        var $validList = $sonList
                            .find('li')
                            .addBack()
                            .filter(function () {
                                var $link = $(this).children('a');
                                return $link.length && $link.attr('url') !== 'javascript:;';
                            });

                        var lastId = $this.prop('last-id');
                        var $sideNav = lastId
                            ? $sonList.find('a[addtabs="' + lastId + '"]')
                            : $validList.first().children('a');

                        if ($sideNav.length && $sideNav.attr('href') !== 'javascript:;') {
                            if (!$sideNav.parent().hasClass('active')) {
                                $sideNav.trigger('click');
                            } else {
                                $sideNav.trigger('click');
                            }
                        }
                    }
                });

                $('#firstnav .nav-addtabs li a').each(function () {
                    $mobilenav.append($(this).clone().addClass('btn btn-app'));
                });

                //点击移动端一级菜单
                $mobilenav.on('click fa.event.mobilenavactive', 'a', function () {
                    $('a', $mobilenav).removeClass('active');
                    $(this).addClass('active');
                    $('.sidebar-menu > li[pid]').addClass('hidden');
                    if ($(this).attr('url') === 'javascript:;') {
                        var $sonlist = $(".sidebar-menu > li[pid='" + $(this).attr('addtabs') + "']");
                        $sonlist.removeClass('hidden');
                    }
                });

                $doc.on('click', '.sidebar-menu li a[addtabs]', function () {
                    var $parents = $(this).parentsUntil('ul.sidebar-menu', 'li');
                    var $topParent = $parents.last();
                    var pid = $topParent.attr('pid');

                    if (pid) {
                        var $navLink = $firstNavTabs.find('li a[addtabs="' + pid + '"]');
                        var lastId = $navLink.attr('last-id');
                        var currentId = $(this).attr('addtabs');

                        if (lastId !== currentId) {
                            $navLink.attr('last-id', currentId);
                            if (!$navLink.closest('li').hasClass('active')) {
                                $navLink.trigger('click');
                            }
                        }

                        $mobilenav.find('a').removeClass('active');
                        $mobilenav.find("a[addtabs='" + pid + "']").addClass('active');
                    }
                    return false;
                });
            }

            // 刷新后更新History
            var $activeLink = $body.find('li.active > a[addtabs][url!="javascript:;"]');
            if (false && $activeLink.length) {
                var menuItem = {
                    id: $activeLink.attr('addtabs'),
                    title: $activeLink.find('span:first').text(),
                    icon: $activeLink.find('i').attr('class'),
                    url: $activeLink.attr('url')
                };
                mainTabManager.updateHistory(menuItem);
            }

            // --- 皮肤切换 ---
            $('[data-skin]').on('click', function () {
                var skin = $(this).data('skin');
                if (!$html.hasClass(skin)) {
                    $html.removeClass(SKINS_CLASS).addClass(skin);
                    $('head').append(
                        '<link rel="stylesheet" href="' +
                            Config.site.cdnurl +
                            '/assets/css/skins/' +
                            skin +
                            '.css" type="text/css" />'
                    );
                    $('.skin-list li.active').removeClass('active');
                    $('.skin-list li a[data-skin="' + skin + '"]')
                        .parent()
                        .addClass('active');
                    createCookie('adminskin', skin);
                }
                return false;
            });

            // 左边样式折叠
            $('[data-layout="sidebar-collapse"]').on('click', function () {
                $('.sidebar-toggle').trigger('click');
            });

            // 显示子菜单
            $('[data-menu="show-submenu"]').on('click', function () {
                createCookie('show_submenu', $(this).prop('checked') ? 1 : 0);
                $sidebarMenu.find('.treeview').not('li.active').toggleClass('treeview-open', $(this).prop('checked'));
                localStorage.setItem('subMenuCollapseOnClick', $(this).prop('checked') ? 0 : 1);
                $('[data-enable="subMenuCollapseOnClick"]')
                    .prop('checked', !$(this).prop('checked'))
                    .prop('disabled', $(this).prop('checked'));
            });

            // 鼠标移到边栏展开
            $('[data-enable="sidebarExpandOnHover"]').on('click', function () {
                sidebarExpandOnHover = $(this).prop('checked') ? 1 : 0;
                localStorage.setItem('sidebarExpandOnHover', sidebarExpandOnHover);
                if (sidebarExpandOnHover) {
                    $body.addClass('sidebar-collapse');
                } else {
                    if (sidebarWasExpanded) {
                        $body.removeClass('sidebar-collapse');
                    }
                }
            });

            // 自动折叠其它子菜单
            $('[data-enable="subMenuCollapseOnClick"]').on('click', function () {
                subMenuCollapseOnClick = $(this).prop('checked') ? 1 : 0;
                localStorage.setItem('subMenuCollapseOnClick', subMenuCollapseOnClick);
            });

            // 显示菜单引导线（默认开启）
            $('[data-menu="sidebar-guide-line"]').on('change', function () {
                var showGuideLine = $(this).prop('checked');
                $body.toggleClass('hide-sidebar-guide-line', !showGuideLine);
                localStorage.setItem('sidebarGuideLine', showGuideLine ? '1' : '0');
            });

            $('[data-toggle="control-sidebar"]').on('click', function () {
                $body.toggleClass('control-sidebar-open');
                var $bg = $('.control-sidebar-bg');
                if (!$bg.length) {
                    $bg = $('<div class="control-sidebar-bg"/>').appendTo('body');
                }
                $bg.off('click').on('click', function () {
                    $body.removeClass('control-sidebar-open');
                });
                return false;
            });

            // 初始状态设置
            if ($body.hasClass('sidebar-collapse')) {
                $('[data-layout="sidebar-collapse"]').attr('checked', 'checked');
            }
            if ($sidebarMenu.hasClass('show-submenu')) {
                $('[data-menu="show-submenu"]').attr('checked', 'checked');
            }
            if (localStorage.getItem('sidebarExpandOnHover') === '1') {
                $('[data-enable="sidebarExpandOnHover"]').trigger('click');
            }
            if (localStorage.getItem('subMenuCollapseOnClick') === '1') {
                $('[data-enable="subMenuCollapseOnClick"]').trigger('click');
            }
            var savedGuideLine = localStorage.getItem('sidebarGuideLine');
            if (savedGuideLine === '0') {
                $('[data-menu="sidebar-guide-line"]').prop('checked', false);
                $body.addClass('hide-sidebar-guide-line');
            } else {
                $('[data-menu="sidebar-guide-line"]').prop('checked', true);
                $body.removeClass('hide-sidebar-guide-line');
            }

            // 高亮当前皮肤
            var skinClass = ($html.attr('class') || '') + ' ' + ($body.attr('class') || '');
            $.each(SKINS, function (_, skin) {
                if (skinClass.indexOf(skin) > -1) {
                    $('.skin-list li a[data-skin="' + skin + '"]')
                        .parent()
                        .addClass('active');
                    return false; // 找到后停止
                }
            });

            var savedColor =
                localStorage.getItem('primaryColor') ||
                getComputedStyle(document.documentElement).getPropertyValue('--primary-color') ||
                '#4259b9';

            function hexToRgb(hex) {
                var result = /^#?([a-f\d]{2})([a-f\d]{2})([a-f\d]{2})$/i.exec(hex);
                return result
                    ? {
                          r: parseInt(result[1], 16),
                          g: parseInt(result[2], 16),
                          b: parseInt(result[3], 16)
                      }
                    : { r: 0, g: 0, b: 0 };
            }

            function setActiveColor(color) {
                $('.primary-color-list .color-item').removeClass('active');
                $('.primary-color-list .color-item[data-color="' + color + '"]').addClass('active');
                $('.primary-color-list input[name="customColor"]').val(color);
                $('.primary-color-list input[name="primaryColor"]').val(color);
            }

            function applyColor(color) {
                var rgb = hexToRgb(color);
                document.documentElement.style.setProperty('--primary-color', color);
                document.documentElement.style.setProperty('--primary-color-rgb', rgb.r + ',' + rgb.g + ',' + rgb.b);
                localStorage.setItem('primaryColor', color);
                createCookie('primaryColor', color);
                setActiveColor(color);
            }

            $(document).on('click', '.primary-color-list .color-item', function () {
                applyColor($(this).data('color'));
            });

            $(document).on('change', '.primary-color-list input[name="customColor"]', function () {
                applyColor($(this).val());
            });

            // 无需应用颜色
            // applyColor(savedColor);

            $win.resize();
        },

        login: function () {
            // 恢复上次登录信息
            var lastlogin = localStorage.getItem('lastlogin');
            if (lastlogin) {
                try {
                    lastlogin = JSON.parse(lastlogin);
                    $('#profile-img').attr('src', Backend.api.cdnurl(lastlogin.avatar));
                    $('#profile-name').val(lastlogin.username);
                } catch (e) {
                    localStorage.removeItem('lastlogin');
                }
            }

            // 错误提示居中
            Fast.config.toastr.positionClass = 'toast-top-center';

            // 表单验证配置
            var $loginForm = $('#login-form');
            $loginForm.data('validator-options', {
                invalid: function (form, errors) {
                    $.each(errors, function (_, msg) {
                        Toastr.error(msg);
                    });
                },
                target: '#errtips'
            });

            // 绑定表单事件
            Form.api.bindevent(
                $loginForm,
                function (data) {
                    localStorage.setItem(
                        'lastlogin',
                        JSON.stringify({
                            id: data.id,
                            username: data.username,
                            avatar: data.avatar
                        })
                    );
                    location.href = Backend.api.fixurl(data.url);
                },
                function () {
                    $('input[name=captcha]').next('.input-group-addon').find('img').trigger('click');
                }
            );
        }
    };

    return Controller;
});
