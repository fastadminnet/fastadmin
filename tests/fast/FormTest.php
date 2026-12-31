<?php

declare(strict_types=1);

namespace tests;

use ArrayObject;
use DOMDocument;
use fast\Arr;
use fast\Form;
use fast\FormBuilder;
use JsonSerializable;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\TestDox;
use Stringable;
use tests\support\TestCase;

/**
 * fast\Form 测试套件
 */
final class FormTest extends TestCase
{
    #[TestDox('token 与魔术静态转发')]
    public function test001(): void
    {
        $fb = FormBuilder::instance();
        Assert::assertSame($fb, FormBuilder::instance());

        $token = $fb->token();
        Assert::assertStringContainsString('name="__token__"', $token);
        Assert::assertStringContainsString('type="hidden"', $token);
        Assert::assertMatchesRegularExpression('/value="[0-9a-f]{32}"/', $token);

        Assert::assertSame($fb->text('username', 'admin'), Form::text('username', 'admin'));
        Assert::assertSame($fb->escape('<b>'), Form::escape('<b>'));
    }

    #[TestDox('escape 处理 null/数组/JsonSerializable/Stringable 与转义开关')]
    public function test002(): void
    {
        $fb = new FormBuilder();

        Assert::assertSame('', $fb->escape(null));
        Assert::assertSame('a&#039;b&quot;&lt;c&gt;&amp;', $fb->escape("a'b\"<c>&"));
        Assert::assertSame('{&quot;x&quot;:&quot;中文&quot;}', $fb->escape(['x' => '中文']));
        Assert::assertSame('&lt;b&gt;', $fb->escape(new class () implements Stringable {
            public function __toString(): string
            {
                return '<b>';
            }
        }));
        Assert::assertSame('{&quot;a&quot;:1}', $fb->escape(new class () implements JsonSerializable {
            public function jsonSerialize(): mixed
            {
                return ['a' => 1];
            }
        }));

        Assert::assertSame('&lt;b&gt;', \fast\e('<b>'));
        Assert::assertSame('', \fast\e(null));

        $fb->setEscapeHtml(false);
        Assert::assertSame("a'b", $fb->escape("a'b"));
        Assert::assertSame('{"x":"中文"}', $fb->escape(['x' => '中文']));
    }

    #[TestDox('attributes 属性构建与安全转义')]
    public function test003(): void
    {
        $fb = new FormBuilder();

        Assert::assertSame('', $fb->attributes([]));
        Assert::assertSame(
            ' name="x" disabled="disabled" data-x="a&quot;b"',
            $fb->attributes(['name' => 'x', 'disabled' => true, 'checked' => false, 'title' => null, 'data-x' => 'a"b'])
        );
        Assert::assertSame(' required="required"', $fb->attributes(['required']));
        Assert::assertSame(' data-json="{&quot;a&quot;:1}"', $fb->attributes(['data-json' => ['a' => 1]]));
        Assert::assertSame(' data-s="&lt;x&gt;"', $fb->attributes(['data-s' => new class () implements Stringable {
            public function __toString(): string
            {
                return '<x>';
            }
        }]));
        Assert::assertSame('', $fb->attributes(['disabled' => false]));
        Assert::assertSame(
            ' data-onfocus="&quot; onfocus=&quot;alert(1)"',
            $fb->attributes(['data-onfocus' => '" onfocus="alert(1)'])
        );
    }

    #[TestDox('label 生成、默认文案、raw 与转义')]
    public function test004(): void
    {
        $fb = new FormBuilder();

        Assert::assertSame('<label for="user_name">User Name</label>', $fb->label('user_name'));
        Assert::assertSame(
            '<label for="email" class="control-label">&lt;b&gt;Email&lt;/b&gt;</label>',
            $fb->label('email', '<b>Email</b>', ['class' => 'control-label'])
        );
        Assert::assertSame(
            '<label for="email"><b>Email</b></label>',
            $fb->label('email', '<b>Email</b>', ['raw' => true])
        );
        Assert::assertStringContainsString('for="a&quot;b"', $fb->label('a"b'));
    }

    #[TestDox('input/text/password/hidden/email/url/file 表单控件')]
    public function test005(): void
    {
        $fb = new FormBuilder();

        $html = $fb->text('username', 'a"b');
        Assert::assertStringContainsString('name="username"', $html);
        Assert::assertStringContainsString('type="text"', $html);
        Assert::assertStringContainsString('class="form-control"', $html);
        Assert::assertStringContainsString('value="a&quot;b"', $html);
        Assert::assertStringNotContainsString('id=', $html);

        // labels 中登记的 name 自动作为 id
        $fb2 = new FormBuilder();
        $fb2->label('email');
        Assert::assertStringContainsString('id="email"', $fb2->text('email', 'a@b.com'));

        $html = $fb->text('username', 'v', ['id' => 'uid', 'class' => 'custom']);
        Assert::assertStringContainsString('id="uid"', $html);
        Assert::assertStringContainsString('class="custom form-control"', $html);

        $html = $fb->password('pwd');
        Assert::assertStringContainsString('type="password"', $html);
        Assert::assertStringContainsString('value=""', $html);
        Assert::assertStringNotContainsString('form-control', $html);

        $html = $fb->hidden('token', 'abc');
        Assert::assertStringContainsString('type="hidden"', $html);
        Assert::assertStringContainsString('value="abc"', $html);

        // 整型等标量值应自动转为字符串（兼容旧调用）
        $html = \fast\Form::hidden('id', 123);
        Assert::assertStringContainsString('value="123"', $html);
        Assert::assertStringContainsString('value="456"', \fast\Form::text('num', 456));

        $html = $fb->email('email', 'a@b.com');
        Assert::assertStringContainsString('type="email"', $html);
        Assert::assertStringContainsString('value="a@b.com"', $html);
        Assert::assertStringContainsString('form-control', $html);

        $html = $fb->url('site', 'https://example.com/?a=1&b=2');
        Assert::assertStringContainsString('type="url"', $html);
        Assert::assertStringContainsString('value="https://example.com/?a=1&amp;b=2"', $html);

        $html = $fb->file('avatar');
        Assert::assertStringContainsString('type="file"', $html);
        Assert::assertStringContainsString('name="avatar"', $html);
        Assert::assertStringNotContainsString('form-control', $html);
        Assert::assertStringContainsString('value=""', $html);

        // 字符串含引号/脚本时不产生额外属性
        $html = $fb->text('x', '"><script>alert(1)</script>');
        Assert::assertStringNotContainsString('<script>', $html);
        Assert::assertStringContainsString('value="&quot;&gt;&lt;script&gt;alert(1)&lt;/script&gt;"', $html);

        // input 支持任意类型（跳过值处理的类型不追加 form-control）
        $html = $fb->input('number', 'age', '18');
        Assert::assertStringContainsString('type="number"', $html);
        Assert::assertStringContainsString('value="18"', $html);
        Assert::assertStringContainsString('form-control', $html);
    }

    #[TestDox('textarea/editor 与 size 解析')]
    public function test006(): void
    {
        $fb = new FormBuilder();

        $html = $fb->textarea('content', '<script>');
        Assert::assertStringContainsString('name="content"', $html);
        Assert::assertStringContainsString('cols="50"', $html);
        Assert::assertStringContainsString('rows="5"', $html);
        Assert::assertStringContainsString('class="form-control"', $html);
        Assert::assertStringContainsString('>&lt;script&gt;</textarea>', $html);
        Assert::assertStringNotContainsString('<script>', $html);

        $html = $fb->textarea('content', 'v', ['size' => '10x8']);
        Assert::assertStringContainsString('cols="10"', $html);
        Assert::assertStringContainsString('rows="8"', $html);
        Assert::assertStringNotContainsString('size=', $html);

        $html = $fb->textarea('content', 'v', ['size' => '10']);
        Assert::assertStringContainsString('cols="10"', $html);
        Assert::assertStringContainsString('rows="5"', $html);

        $html = $fb->editor('content', 'hello');
        Assert::assertStringContainsString('editor', $html);
        Assert::assertStringContainsString('form-control', $html);
        Assert::assertStringContainsString('>hello</textarea>', $html);
    }

    #[TestDox('slider 滑块组件')]
    public function test007(): void
    {
        $fb = new FormBuilder();
        $html = $fb->slider('level', 0, 100, 5, 50);
        Assert::assertStringContainsString('data-slider-min="0"', $html);
        Assert::assertStringContainsString('data-slider-max="100"', $html);
        Assert::assertStringContainsString('data-slider-step="5"', $html);
        Assert::assertStringContainsString('data-slider-value="50"', $html);
        Assert::assertStringContainsString('class="slider form-control"', $html);
        Assert::assertStringContainsString('value="50"', $html);
        Assert::assertStringContainsString('type="text"', $html);
    }

    #[TestDox('select 下拉框：选中、数组、optgroup、转义')]
    public function test008(): void
    {
        $fb = new FormBuilder();

        $html = $fb->select('status', ['normal' => '正常', 'hidden' => '<隐藏>'], 'hidden', ['id' => 'st']);
        Assert::assertStringContainsString('id="st"', $html);
        Assert::assertStringContainsString('name="status"', $html);
        Assert::assertStringContainsString('class="form-control"', $html);
        Assert::assertStringContainsString('<option value="normal">正常</option>', $html);
        Assert::assertStringContainsString('<option value="hidden" selected="selected">&lt;隐藏&gt;</option>', $html);

        $html = $fb->select('multi', ['a' => 'A', 'b' => 'B', 'c' => 'C'], ['a', 'c']);
        Assert::assertStringContainsString('<option value="a" selected="selected">A</option>', $html);
        Assert::assertStringContainsString('<option value="b">B</option>', $html);
        Assert::assertStringContainsString('<option value="c" selected="selected">C</option>', $html);

        $html = $fb->select('num', [1 => 'One', 2 => 'Two'], 2);
        Assert::assertStringContainsString('<option value="1">One</option>', $html);
        Assert::assertStringContainsString('<option value="2" selected="selected">Two</option>', $html);

        $html = $fb->select('city', [
            '浙江' => ['hangzhou' => '杭州', 'ningbo' => '宁波'],
            '江苏' => ['nanjing' => '南京'],
        ], 'hangzhou');
        Assert::assertStringContainsString('<optgroup label="浙江">', $html);
        Assert::assertStringContainsString('<option value="hangzhou" selected="selected">杭州</option>', $html);
        Assert::assertStringContainsString('<optgroup label="江苏">', $html);

        $html = $fb->select('x', ['v' => 'D'], null, ['class' => 'form-control custom']);
        Assert::assertStringContainsString('class="form-control custom"', $html);

        $html = $fb->selects('multi', ['a' => 'A']);
        Assert::assertStringContainsString('multiple="multiple"', $html);

        $html = $fb->selectpicker('pick', ['a' => 'A'], 'a');
        Assert::assertStringContainsString('selectpicker', $html);
        Assert::assertStringContainsString('form-control', $html);

        $html = $fb->selectpickers('picks', ['a' => 'A']);
        Assert::assertStringContainsString('selectpicker', $html);
        Assert::assertStringContainsString('multiple="multiple"', $html);
    }

    #[TestDox('selectpage/selectpages/citypicker 动态与城市组件')]
    public function test009(): void
    {
        $fb = new FormBuilder();

        $html = $fb->selectpage('user_id', '5', '/api/user/index');
        Assert::assertStringContainsString('data-source="/api/user/index"', $html);
        Assert::assertStringContainsString('data-field="name"', $html);
        Assert::assertStringContainsString('data-primary-key="id"', $html);
        Assert::assertStringContainsString('selectpage', $html);
        Assert::assertStringContainsString('form-control', $html);
        Assert::assertStringContainsString('value="5"', $html);

        $html = $fb->selectpage('user_id', 5, '/api/user/index', 'nickname', 'uid');
        Assert::assertStringContainsString('data-field="nickname"', $html);
        Assert::assertStringContainsString('data-primary-key="uid"', $html);
        Assert::assertStringContainsString('value="5"', $html);

        $html = $fb->selectpages('user_ids', '1,2', '/api/user/index');
        Assert::assertStringContainsString('data-multiple="true"', $html);
        Assert::assertStringContainsString('data-source="/api/user/index"', $html);

        $html = $fb->citypicker('city', '北京');
        Assert::assertStringContainsString("<div class='control-relative'>", $html);
        Assert::assertStringContainsString('data-toggle="city-picker"', $html);
        Assert::assertStringContainsString('value="北京"', $html);
    }

    #[TestDox('switcher 开关组件')]
    public function test010(): void
    {
        $fb = new FormBuilder();

        $html = $fb->switcher('status', 1);
        Assert::assertStringContainsString('id="c-status"', $html);
        Assert::assertStringContainsString('name="status"', $html);
        Assert::assertStringContainsString('value="1"', $html);
        Assert::assertStringContainsString('data-toggle="switcher"', $html);
        Assert::assertStringContainsString('data-input-id="c-status"', $html);
        Assert::assertStringContainsString('data-yes="1"', $html);
        Assert::assertStringContainsString('data-no="0"', $html);
        Assert::assertStringContainsString('fa-toggle-on text-success', $html);
        Assert::assertStringNotContainsString('fa-flip-horizontal', $html);

        $html = $fb->switcher('status', 0);
        Assert::assertStringContainsString('fa-flip-horizontal text-gray', $html);

        $html = $fb->switcher('status', 5);
        Assert::assertStringContainsString('switcher-unknown-val', $html);
        Assert::assertStringContainsString('fa-question-circle', $html);

        $html = $fb->switcher('status', 'Y', ['yes' => 'Y', 'no' => 'N', 'color' => 'danger', 'data-foo' => 'bar']);
        Assert::assertStringContainsString('data-yes="Y"', $html);
        Assert::assertStringContainsString('data-no="N"', $html);
        Assert::assertStringContainsString('text-danger', $html);
        Assert::assertStringContainsString('data-foo="bar"', $html);
        Assert::assertStringNotContainsString('text-success', $html);

        $html = $fb->switcher('status', 1, ['disabled' => true]);
        Assert::assertStringContainsString('btn-switcher disabled', $html);
    }

    #[TestDox('datepicker/timepicker/datetimepicker 及其区间组件')]
    public function test011(): void
    {
        $fb = new FormBuilder();
        $ts = 1700000000;

        $html = $fb->datepicker('birthday', $ts);
        Assert::assertStringContainsString('value="' . date('Y-m-d', $ts) . '"', $html);
        Assert::assertStringContainsString('data-date-format="YYYY-MM-DD"', $html);
        Assert::assertStringContainsString('datetimepicker', $html);

        $html = $fb->datepicker('birthday', '2026-01-02');
        Assert::assertStringContainsString('value="2026-01-02"', $html);

        $html = $fb->timepicker('alarm', $ts);
        Assert::assertStringContainsString('value="' . date('H:i:s', $ts) . '"', $html);
        Assert::assertStringContainsString('data-date-format="HH:mm:ss"', $html);

        $html = $fb->datetimepicker('created', '2026-01-02 03:04:05');
        Assert::assertStringContainsString('value="2026-01-02 03:04:05"', $html);
        Assert::assertStringContainsString('data-date-format="YYYY-MM-DD HH:mm:ss"', $html);
        Assert::assertStringContainsString('data-use-current="true"', $html);

        $html = $fb->datetimepicker('created', $ts);
        Assert::assertStringContainsString('value="' . date('Y-m-d H:i:s', $ts) . '"', $html);

        $html = $fb->daterange('range', '2026-01-01 - 2026-01-31');
        Assert::assertStringContainsString('data-locale="{&quot;format&quot;:&quot;YYYY-MM-DD&quot;}"', $html);
        Assert::assertStringContainsString('datetimerange', $html);
        Assert::assertStringContainsString('value="2026-01-01 - 2026-01-31"', $html);

        $html = $fb->timerange('time_range', '09:00:00 - 18:00:00');
        Assert::assertStringContainsString('data-locale="{&quot;format&quot;:&quot;HH:mm:ss&quot;}"', $html);
        Assert::assertStringContainsString('data-ranges="[]"', $html);
        Assert::assertStringContainsString('data-show-custom-range-label="false"', $html);
        Assert::assertStringContainsString('data-time-picker="true"', $html);

        $html = $fb->datetimerange('dt_range', '2026-01-01 00:00:00 - 2026-01-02 00:00:00');
        Assert::assertStringContainsString('data-locale="{&quot;format&quot;:&quot;YYYY-MM-DD HH:mm:ss&quot;}"', $html);
        Assert::assertStringContainsString('class="datetimerange form-control"', $html);
    }

    #[TestDox('fieldlist 字段列表组件')]
    public function test012(): void
    {
        $fb = new FormBuilder();

        $html = $fb->fieldlist('items', ['a' => '1'], ['列A', '列B'], '<li>@name</li>', ['class' => 'extra']);
        Assert::assertStringContainsString('data-name="items"', $html);
        Assert::assertStringContainsString('data-template="&lt;li&gt;@name&lt;/li&gt;"', $html);
        Assert::assertStringContainsString('<ins>列A</ins>', $html);
        Assert::assertStringContainsString('<ins>列B</ins>', $html);
        Assert::assertStringContainsString('btn-append', $html);
        Assert::assertStringContainsString('name="items"', $html);
        Assert::assertStringContainsString('>{&quot;a&quot;:&quot;1&quot;}</textarea>', $html);
        Assert::assertStringContainsString('class="extra"', $html);

        $html = $fb->fieldlist('f', 'v', ['<script>title</script>'], '<b>x</b>', []);
        Assert::assertStringNotContainsString('<script>title</script>', $html);
        Assert::assertStringContainsString('&lt;script&gt;title&lt;/script&gt;', $html);
        Assert::assertStringContainsString('data-template="&lt;b&gt;x&lt;/b&gt;"', $html);
        Assert::assertStringContainsString('>v</textarea>', $html);

        $html = $fb->fieldlist('plain', null);
        Assert::assertSame(2, substr_count($html, '<ins>'));
    }

    #[TestDox('cxselect 联动组件')]
    public function test013(): void
    {
        $fb = new FormBuilder();

        $html = $fb->cxselect('/api/cxselect', ['province', 'city'], ['province' => '110000', 'city' => '110100']);
        Assert::assertStringContainsString('data-toggle="cxselect"', $html);
        Assert::assertStringContainsString('data-selects="cxselect-1,cxselect-2"', $html);
        Assert::assertStringContainsString('class="cxselect-1 form-control"', $html);
        Assert::assertStringContainsString('name="province"', $html);
        Assert::assertStringContainsString('data-value="110000"', $html);
        Assert::assertStringContainsString('data-url="/api/cxselect?level=1&amp;name=province"', $html);
        Assert::assertStringContainsString('data-url="/api/cxselect?level=2&amp;name=city"', $html);

        $html = $fb->cxselect('/api/cxselect?type=1', ['province', 'city'], [1, 2]);
        Assert::assertStringContainsString('data-url="/api/cxselect?type=1&amp;level=1&amp;name=province"', $html);
        Assert::assertStringContainsString('data-url="/api/cxselect?type=1&amp;level=2&amp;name=city"', $html);
        Assert::assertStringContainsString('data-value="1"', $html);
        Assert::assertStringContainsString('data-value="2"', $html);

        $html = $fb->cxselect('/api/<script>', ['province']);
        Assert::assertStringNotContainsString('<script>', $html);
        Assert::assertStringContainsString('&lt;script&gt;', $html);
    }

    #[TestDox('selectRange/selectYear/selectMonth')]
    public function test014(): void
    {
        $fb = new FormBuilder();

        $html = $fb->selectRange('year', 2020, 2022, 2021);
        Assert::assertStringContainsString('<option value="2020">2020</option>', $html);
        Assert::assertStringContainsString('<option value="2021" selected="selected">2021</option>', $html);
        Assert::assertStringContainsString('<option value="2022">2022</option>', $html);
        Assert::assertSame(3, substr_count($html, '<option'));

        $html = $fb->selectYear('year', 2020, 2021, 2020);
        Assert::assertSame(2, substr_count($html, '<option'));
        Assert::assertStringContainsString('<option value="2020" selected="selected">2020</option>', $html);

        $html = $fb->selectMonth('month', 3);
        Assert::assertSame(12, substr_count($html, '<option'));
        Assert::assertStringContainsString('<option value="3" selected="selected">03</option>', $html);
        Assert::assertStringContainsString('<option value="12">12</option>', $html);

        $html = $fb->selectMonth('month', null, [], '%Y-%m');
        Assert::assertStringContainsString('<option value="3">' . date('Y') . '-03</option>', $html);
    }

    #[TestDox('checkbox/checkboxs/radio/radios 选择控件')]
    public function test015(): void
    {
        $fb = new FormBuilder();

        $html = $fb->checkbox('agree', '1', true);
        Assert::assertStringContainsString('type="checkbox"', $html);
        Assert::assertStringContainsString('name="agree"', $html);
        Assert::assertStringContainsString('value="1"', $html);
        Assert::assertStringContainsString('checked="checked"', $html);

        $html = $fb->checkbox('agree', '1', false);
        Assert::assertStringNotContainsString('checked', $html);

        $html = $fb->checkboxs('hobby', ['reading' => '阅读', 'music' => '音乐'], ['music']);
        Assert::assertStringContainsString('<div class="checkbox">', $html);
        Assert::assertStringContainsString('name="hobby[reading]"', $html);
        Assert::assertStringContainsString('value="reading"', $html);
        Assert::assertStringContainsString('name="hobby[music]"', $html);
        Assert::assertStringContainsString('value="music"', $html);
        Assert::assertStringContainsString('checked="checked"', $html);
        Assert::assertStringContainsString('for="hobby-reading"', $html);
        Assert::assertStringContainsString('阅读', $html);
        Assert::assertStringContainsString('音乐', $html);

        $html = $fb->checkboxs('hobby', ['a' => '<bad>'], 'a');
        Assert::assertStringNotContainsString('<bad>', $html);
        Assert::assertStringContainsString('&lt;bad&gt;', $html);
        Assert::assertStringContainsString('checked="checked"', $html);

        $html = $fb->radio('gender', '2', true);
        Assert::assertStringContainsString('type="radio"', $html);
        Assert::assertStringContainsString('value="2"', $html);
        Assert::assertStringContainsString('checked="checked"', $html);

        $html = $fb->radios('gender', ['1' => '男', '2' => '女'], '2');
        Assert::assertStringContainsString('<div class="radio">', $html);
        Assert::assertStringContainsString('name="gender"', $html);
        Assert::assertStringContainsString('value="1"', $html);
        Assert::assertStringContainsString('value="2"', $html);
        Assert::assertStringContainsString('checked="checked"', $html);
        Assert::assertStringContainsString('男', $html);
        Assert::assertStringContainsString('女', $html);

        // 未指定选中项时默认选中第一个
        $html = $fb->radios('gender', ['m' => '男', 'f' => '女']);
        Assert::assertTrue(
            preg_match('/<input[^>]*(?:value="m"[^>]*checked="checked"|checked="checked"[^>]*value="m")/', $html) === 1,
            '默认第一个选项应选中: ' . $html
        );
        Assert::assertSame(1, substr_count($html, 'checked="checked"'));
    }

    #[TestDox('uploader/image/images/upload/uploads 上传组件')]
    public function test016(): void
    {
        $fb = new FormBuilder();

        $html = $fb->upload('file', 'a.txt');
        Assert::assertStringContainsString('id="faupload-file"', $html);
        Assert::assertStringContainsString('id="fachoose-file"', $html);
        Assert::assertStringContainsString('data-input-id="c-file"', $html);
        Assert::assertStringContainsString('data-preview-id="p-file"', $html);
        Assert::assertStringContainsString('name="file"', $html);
        Assert::assertStringContainsString('value="a.txt"', $html);
        Assert::assertStringContainsString('id="c-file"', $html);
        Assert::assertStringContainsString('id="p-file"', $html);
        Assert::assertStringContainsString('faupload-preview', $html);
        Assert::assertStringContainsString('btn btn-danger faupload', $html);
        Assert::assertStringContainsString('btn btn-danger fachoose', $html);

        $html = $fb->image('avatar', 'a.jpg');
        Assert::assertStringContainsString('data-mimetype="image/gif,image/jpeg,image/png,image/jpg,image/bmp"', $html);

        $html = $fb->images('gallery', '');
        Assert::assertStringContainsString('data-multiple="true"', $html);
        Assert::assertStringContainsString('data-mimetype="image/gif,image/jpeg,image/png,image/jpg,image/bmp"', $html);

        $html = $fb->uploads('docs', '');
        Assert::assertStringContainsString('data-multiple="true"', $html);

        $html = $fb->upload('doc', '', ['placeholder' => 'x'], ['data-max' => '5'], false, false);
        Assert::assertStringContainsString('data-max="5"', $html);
        Assert::assertStringContainsString('placeholder="x"', $html);
        Assert::assertStringContainsString('faupload-doc', $html);
        Assert::assertStringNotContainsString('fachoose-doc', $html);
        Assert::assertStringNotContainsString('faupload-preview', $html);

        $html = $fb->upload('doc', '', [], false, false, false);
        Assert::assertStringNotContainsString('btn-danger faupload', $html);
        Assert::assertStringNotContainsString('btn-danger fachoose', $html);
        Assert::assertStringNotContainsString('faupload-preview', $html);

        // 数组形式的 name 清洗 DOM id
        $html = $fb->upload('files[]', '');
        Assert::assertStringContainsString('id="c-files"', $html);
        Assert::assertStringContainsString('id="p-files"', $html);
        Assert::assertStringContainsString('name="files[]"', $html);
    }

    #[TestDox('button 按钮组件')]
    public function test017(): void
    {
        $fb = new FormBuilder();

        Assert::assertSame('<button type="button">提交</button>', $fb->button('提交'));
        Assert::assertSame(
            '<button type="submit" class="btn">保存</button>',
            $fb->button('保存', ['type' => 'submit', 'class' => 'btn'])
        );
        Assert::assertSame(
            '<button type="button">&lt;script&gt;alert(1)&lt;/script&gt;</button>',
            $fb->button('<script>alert(1)</script>')
        );
        Assert::assertSame(
            '<button type="button"><i class="fa fa-check"></i> 确定</button>',
            $fb->button('<i class="fa fa-check"></i> 确定', ['raw' => true])
        );
        Assert::assertStringNotContainsString('raw=', $fb->button('<b>x</b>', ['raw' => true]));
    }

    #[TestDox('XSS 回归：属性名白名单、二次编码与各组件 DOM 安全')]
    public function test018(): void
    {
        $fb = new FormBuilder();
        libxml_use_internal_errors(true);

        $loadDom = static function (string $html): DOMDocument {
            $dom = new DOMDocument();
            $dom->loadHTML('<div>' . $html . '</div>');
            libxml_clear_errors();
            return $dom;
        };
        $assertCleanDom = static function (string $html) use ($loadDom): void {
            $dom = $loadDom($html);
            Assert::assertSame(0, $dom->getElementsByTagName('script')->length, '不应产生 script 标签: ' . $html);
            foreach ($dom->getElementsByTagName('*') as $element) {
                foreach ($element->attributes as $attr) {
                    $name = strtolower($attr->nodeName);
                    Assert::assertFalse(str_starts_with($name, 'on'), '不应产生事件属性 ' . $name . ': ' . $html);
                }
            }
        };

        // 预编码实体必须再次编码 &，避免浏览器解析后 DOM value 还原为 HTML 标签
        Assert::assertSame('&amp;lt;script&amp;gt;', $fb->escape('&lt;script&gt;'));
        $dom = $loadDom($fb->text('t', '&lt;img src=x onerror=alert(1)&gt;'));
        Assert::assertSame(
            '&lt;img src=x onerror=alert(1)&gt;',
            $dom->getElementsByTagName('input')->item(0)->getAttribute('value')
        );

        // 非法 UTF-8 使用替换字符而非整串丢弃
        Assert::assertSame("\xEF\xBF\xBD", $fb->escape("\xC0"));

        // 属性名中的空白、/、= 等字符不得拆分出额外事件属性
        Assert::assertSame(
            ' data-ok="yes" aria-label="L" xlink:href="#"',
            $fb->attributes([
                'x onmouseover'     => 'alert(1)',
                'data-a/onfocus'    => 'alert(1)',
                'a=onload'          => 'alert(1)',
                'foo><script>'      => 'alert(1)',
                ''                  => 'x',
                'data-ok'           => 'yes',
                'aria-label'        => 'L',
                'xlink:href'        => '#',
            ])
        );

        $assertCleanDom($fb->button('</button><script>alert(1)</script>'));
        $assertCleanDom($fb->button('<img src=x onerror=alert(1)>'));

        $text = $fb->text('t', '"><script>alert(1)</script>', [
            'x onmouseover'  => 'alert(1)',
            'data-a/onfocus' => 'alert(1)',
            'data-payload'   => '&quot; autofocus onfocus=&quot;alert(1)',
        ]);
        $assertCleanDom($text);
        $dom = $loadDom($text);
        Assert::assertFalse($dom->getElementsByTagName('input')->item(0)->hasAttribute('onmouseover'));

        $assertCleanDom($fb->select('s', [
            '"><script>alert(1)</script>' => '<img src=x onerror=alert(1)>',
            '<g>'                        => ['k"><script>' => 'v'],
        ], 'x'));
        $assertCleanDom($fb->textarea('ta', '</textarea><script>alert(1)</script>'));
        $assertCleanDom($fb->label('l" onmouseover="alert(1)', '<script>alert(1)</script>'));
        $assertCleanDom($fb->switcher('st', 1, [
            'color' => 'x" onmouseover="alert(1)',
            'yes'   => '" onmouseover="alert(1)',
        ]));
        $fieldlist = $fb->fieldlist(
            'f',
            '</textarea><script>alert(1)</script>',
            ['<img src=x onerror=1>'],
            '<b>@key</b>',
            ['x onload' => 'alert(1)']
        );
        $assertCleanDom($fieldlist);

        $uploader = $fb->upload('u', '"><script>alert(1)</script>', ['x onfocus' => 'alert(1)']);
        $assertCleanDom($uploader);
        Assert::assertStringContainsString('<i class="fa fa-upload"></i>', $uploader);
        Assert::assertStringContainsString('<i class="fa fa-list"></i>', $uploader);
        Assert::assertStringNotContainsString(' raw=', $uploader);
    }

    #[TestDox('Arr 工具类与命名空间辅助函数')]
    public function test019(): void
    {
        Assert::assertTrue(Arr::accessible([]));
        Assert::assertTrue(Arr::accessible(new ArrayObject()));
        Assert::assertFalse(Arr::accessible('x'));
        Assert::assertFalse(Arr::accessible(null));

        Assert::assertTrue(Arr::exists(['a' => null], 'a'));
        Assert::assertFalse(Arr::exists(['a' => 1], 'b'));
        Assert::assertTrue(Arr::exists(new ArrayObject(['a' => 1]), 'a'));
        Assert::assertFalse(Arr::exists(new ArrayObject(['a' => 1]), 'b'));

        $data = ['a' => ['b' => ['c' => 1]], 'x' => 2];
        Assert::assertSame(1, Arr::get($data, 'a.b.c'));
        Assert::assertSame('default', Arr::get($data, 'a.b.missing', 'default'));
        Assert::assertSame($data, Arr::get($data, null));
        Assert::assertSame('default', Arr::get('not-array', 'a', 'default'));

        Assert::assertSame(['x' => 2], Arr::except($data, ['a']));
        Assert::assertSame(['a' => ['b' => []], 'x' => 2], Arr::except($data, ['a.b.c']));

        $arr = ['a' => ['b' => ['c' => 1, 'd' => 2]], 'x' => 3];
        Arr::forget($arr, ['a.b.c', 'x']);
        Assert::assertSame(['a' => ['b' => ['d' => 2]]], $arr);

        Assert::assertSame(1, \fast\array_get($data, 'a.b.c'));
        Assert::assertSame('d', \fast\array_get($data, 'missing', 'd'));
        Assert::assertSame(['x' => 2], \fast\array_except($data, 'a'));
    }
}
