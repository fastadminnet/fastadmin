define([], function () {
    // Tab 管理器类
    const TabManager = function (config) {
        this.tabPrefix = config.tabPrefix;
        this.$nav = config.nav; // 传入jQuery对象
        this.$contentWrapper = config.contentWrapper || $('.tab-addtabs'); // 传入jQuery对象
        this.$container = config.container;
        this.loading = false; //是否启用Loading效果
        this.iframeForceRefresh = false; //点击后强制加载对应的iframe
        this.iframeForceRefreshTable = true; //点击后强制刷新对应的iframe中的table
    };

    TabManager.prototype = {
        // 生成 tabId
        getTabId: function (itemId) {
            return `${this.tabPrefix}${itemId}`;
        },

        // 添加选项卡
        add: function (menuItem) {
            const tabId = this.getTabId(menuItem.id);
            const $existingTab = $(`#${tabId}`);

            if ($existingTab.length > 0) {
                this.switch(tabId);
                this.refreshIframe(menuItem.id);
            } else {
                const $tab = this.createTabElement(tabId, menuItem);
                this.$nav.append($tab);

                const $pane = this.createPaneElement(tabId, menuItem);
                const $loading = $("<div class='tab-pane-loading'><i class='loading-spinner'></i></div>");
                if (this.loading) {
                    $pane.append($loading);
                    $pane.find('iframe').on('load error', function () {
                        $loading.fadeOut(300);
                    });
                }
                this.$contentWrapper.append($pane);

                this.switch(tabId);
                this.checkNavScroll();
                this.scrollToTab($tab);
            }
        },

        // 更新浏览器历史记录
        updateHistory: function (menuItem) {
            if (!menuItem) {
                const id = this.$nav.find('li.active').find('>a[data-id]').data('id');
                const $anchor = $('a[addtabs=' + id + ']:first');
                if ($anchor.length === 0)
                    return;
                menuItem = {
                    id: $anchor.attr('addtabs'),
                    title: $anchor.find('span:first').text(),
                    icon: $anchor.find('i').attr('class'),
                    url: $anchor.attr('url')
                };
            }

            document.title = menuItem.title;
            const url = menuItem.url;
            const pushUrl = url.indexOf("ref=addtabs") === -1 ? (url + (url.indexOf("?") > -1 ? "&" : "?") + "ref=addtabs") : url;
            history.pushState(menuItem, menuItem.title, pushUrl);
        },

        // 刷新iframe
        refreshIframe: function (id, force) {
            const $iframe = this.$contentWrapper.find('#' + this.getTabId(id) + ' > iframe');
            //强制刷新iframe
            if (this.iframeForceRefresh || force) {
                $iframe.attr('src', function (i, val) {
                    return val;
                });
            } else if (this.iframeForceRefreshTable) {
                try {
                    //检测iframe中是否存在刷新按钮
                    if ($iframe.contents().find(".btn-refresh:not([data-force-refresh=false])").length > 0) {
                        $iframe[0].contentWindow.$(".btn-refresh:not([data-force-refresh=false])").trigger("click");
                    }
                } catch (e) {
                }
            }
        },

        // 创建 tab 元素
        createTabElement: function (tabId, menuItem) {
            var icon = menuItem.icon.trim();
            icon = icon || 'fa-circle-o';
            return $(`<li><a href="#${tabId}" data-id="${menuItem.id}" data-toggle="tab"><i class="fa ${icon}"></i> ${menuItem.title}</a><span class="tab-close" title="关闭"></span></li>`);
        },

        // 创建 pane 元素
        createPaneElement: function (tabId, menuItem) {
            var url = menuItem.url;
            if (url.indexOf('addtabs=') === -1) {
                url += (url.indexOf('?') !== -1 ? '&' : '?') + 'addtabs=1';
            }
            return $(`<div role="tabpanel" class="tab-pane" id="${tabId}"><iframe src="${url}" width="100%" height="100%" border="0" scrolling-x="no" scrolling-y="auto" allowtransparency="yes"></iframe>`);
        },

        // 切换选项卡
        switch: function (tabId) {
            this.$nav.find('li').removeClass('active');
            this.$contentWrapper.find('.tab-pane').removeClass('active');

            this.$nav.find(`a[href="#${tabId}"]`).parent().addClass('active');
            this.$nav.find(`a[href="#${tabId}"]`).trigger('fa.event.navactive');
            this.$contentWrapper.find(`#${tabId}`).addClass('active');

            this.scrollToActiveTab();
            this.updateHistory();
        },

        // 关闭选项卡
        close: function (tabId) {
            const $tab = this.$nav.find(`a[href="#${tabId}"]`).parent();
            const $pane = this.$contentWrapper.find(`#${tabId}`);
            const isActive = $tab.hasClass('active');

            $tab.remove();
            $pane.remove();

            if (isActive) {
                const $remainingTabs = this.$nav.find('li');
                if ($remainingTabs.length > 0) {
                    const $nextTab = $remainingTabs.last();
                    $nextTab.find('a').trigger('click');
                    // const nextTabId = $nextTab.find('a').attr('href').substring(1);
                    // this.switch(nextTabId);
                }
            }

            this.checkNavScroll();
        },

        // 初始化 popstate（浏览器前进/后退）
        initPopstate: function () {
            const self = this;
            $(window).on('popstate', function (e) {
                const state = e.originalEvent.state;

                if (state && state.id) {
                    const tabId = self.getTabId(state.id);
                    const $tab = $(`#${tabId}`);
                    if ($tab.length > 0) {
                        self.switch(tabId);
                    }
                }
            });
        },

        // 初始化
        init: function () {
            this.initScroll();
            this.bindEvent();
        },
        bindEvent: function () {
            const self = this;
            this.$nav.on('click', '.tab-close', function (e) {
                e.preventDefault();
                e.stopPropagation();
                self.close(self.getTabId($(this).prev().data('id')));
            });
        },
        // 初始化导航滚动
        initScroll: function () {
            const self = this;

            // 检查是否已存在滚动按钮，避免重复添加
            if (this.$container.find('.nav-scroll-left').length === 0) {
                this.$container.prepend('<button class="nav-scroll-btn nav-scroll-left" data-direction="left"><i class="fa fa-chevron-left"></i></button>');
            }
            if (this.$container.find('.nav-scroll-right').length === 0) {
                this.$container.append('<button class="nav-scroll-btn nav-scroll-right" data-direction="right"><i class="fa fa-chevron-right"></i></button>');
            }

            // 绑定滚动按钮事件
            this.$container.on('click', '.nav-scroll-btn', function () {
                self.scrollNav($(this).data('direction'));
            });

            // 检查是否需要显示滚动按钮
            this.checkNavScroll();
        },

        // 检查导航是否需要滚动
        checkNavScroll: function () {
            const $nav = this.$nav;

            if ($nav.length === 0) return;

            const navWidth = Math.ceil($nav[0].scrollWidth);
            const containerWidth = Math.ceil($nav.parent().width());

            if (navWidth > containerWidth) {
                this.$container.find('.nav-scroll-btn').addClass('visible');
            } else {
                this.$container.find('.nav-scroll-btn').removeClass('visible');
            }

            // 更新按钮状态
            this.updateScrollButtons();
        },

        // 滚动导航
        scrollNav: function (direction) {
            const self = this;
            const $nav = this.$nav;
            const scrollAmount = 150;

            if (direction === 'left') {
                $nav.stop().animate({
                    scrollLeft: $nav.scrollLeft() - scrollAmount
                }, 200, function () {
                    self.updateScrollButtons();
                });
            } else {
                $nav.stop().animate({
                    scrollLeft: $nav.scrollLeft() + scrollAmount
                }, 200, function () {
                    self.updateScrollButtons();
                });
            }
        },

        // 更新滚动按钮状态
        updateScrollButtons: function () {
            const $nav = this.$nav;

            if ($nav.length === 0) return;

            const scrollLeft = $nav.scrollLeft();
            const navWidth = $nav[0].scrollWidth;
            const containerWidth = $nav.parent().width();

            // 左按钮：到达最左边时隐藏或变淡
            this.$container.find('.nav-scroll-left').toggleClass('disabled', scrollLeft <= 0);

            // 右按钮：到达最右边时隐藏或变淡
            this.$container.find('.nav-scroll-right').toggleClass('disabled', scrollLeft + containerWidth >= navWidth - 5);
        },

        // 滚动到当前活动的选项卡
        scrollToActiveTab: function () {

            const self = this;
            const $nav = this.$nav;
            const $activeTab = $nav.find('li.active');

            if ($activeTab.length === 0) return;

            const tabLeft = $activeTab.offset().left - $nav.offset().left;
            const tabWidth = $activeTab.outerWidth();
            const navScrollLeft = $nav.scrollLeft();
            const containerWidth = $nav.parent().find('.nav-scroll-right').hasClass('visible')
                ? $nav.parent().outerWidth() - 60
                : $nav.parent().width();

            // 如果活动标签在可视区域外
            if (tabLeft < 0) {
                // 标签在左边不可见
                $nav.stop().animate({
                    scrollLeft: navScrollLeft + tabLeft - 20
                }, 200, function () {
                    self.updateScrollButtons();
                });
            } else if (tabLeft + tabWidth > containerWidth) {
                // 标签在右边不可见
                $nav.stop().animate({
                    scrollLeft: navScrollLeft + tabLeft + tabWidth - containerWidth + 20
                }, 200, function () {
                    self.updateScrollButtons();
                });
            } else {
                this.updateScrollButtons();
            }
        },

        // 滚动到指定选项卡
        scrollToTab: function ($tab) {
            if ($tab.length === 0) return;

            const self = this;
            const $nav = this.$nav;
            const tabLeft = $tab.offset().left - $nav.offset().left;
            const tabWidth = $tab.outerWidth();
            const navScrollLeft = $nav.scrollLeft();
            const containerWidth = $nav.parent().find('.nav-scroll-right').hasClass('visible')
                ? $nav.parent().outerWidth() - 60
                : $nav.parent().width();

            // 如果标签在可视区域外
            if (tabLeft < 0) {
                // 标签在左边不可见
                $nav.stop().animate({
                    scrollLeft: navScrollLeft + tabLeft - 20
                }, 200, function () {
                    self.updateScrollButtons();
                });
            } else if (tabLeft + tabWidth > containerWidth) {
                // 标签在右边不可见
                $nav.stop().animate({
                    scrollLeft: navScrollLeft + tabLeft + tabWidth - containerWidth + 20
                }, 200, function () {
                    self.updateScrollButtons();
                });
            }
        }
    };
    return TabManager;
});