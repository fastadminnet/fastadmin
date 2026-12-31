<?php

declare(strict_types=1);

namespace fast;

use ArrayAccess;
use JsonSerializable;
use Stringable;

/**
 * 表单元素生成
 * @class   Form
 * @package fast
 *
 * @method static string token(string $name = '__token__', string $type = 'md5') 生成Token
 * @method static string label(string $name, ?string $value = null, array $options = []) label标签
 * @method static string input(string $type, string $name, ?string $value = null, array $options = []) 按类型生成文本框
 * @method static string text(string $name, ?string $value = null, array $options = []) 普通文本框
 * @method static string password(string $name, array $options = []) 密码文本框
 * @method static string hidden(string $name, ?string $value = null, array $options = []) 隐藏文本框
 * @method static string email(string $name, ?string $value = null, array $options = []) Email文本框
 * @method static string url(string $name, ?string $value = null, array $options = []) URL文本框
 * @method static string file(string $name, array $options = []) 文件上传组件
 * @method static string textarea(string $name, ?string $value = null, array $options = []) 多行文本框
 * @method static string editor(string $name, ?string $value = null, array $options = []) 富文本编辑器
 * @method static string select(string $name, array $list = [], mixed $selected = null, array $options = []) 下拉列表组件
 * @method static string selects(string $name, array $list = [], mixed $selected = null, array $options = []) 下拉列表组件(多选)
 * @method static string selectpicker(string $name, array $list = [], mixed $selected = null, array $options = []) 下拉列表组件(友好)
 * @method static string selectpickers(string $name, array $list = [], mixed $selected = null, array $options = []) 下拉列表组件(友好)(多选)
 * @method static string selectpage(string $name, mixed $value, string $url, ?string $field = null, ?string $primaryKey = null, array $options = []) 动态下拉列表组件
 * @method static string selectpages(string $name, mixed $value, string $url, ?string $field = null, ?string $primaryKey = null, array $options = []) 动态下拉列表组件(多选)
 * @method static string citypicker(string $name, mixed $value, array $options = []) 城市选择组件
 * @method static string switcher(string $name, mixed $value, array $options = []) 切换组件
 * @method static string datepicker(string $name, mixed $value, array $options = []) 日期选择组件
 * @method static string timepicker(string $name, mixed $value, array $options = []) 时间选择组件
 * @method static string datetimepicker(string $name, mixed $value, array $options = []) 日期时间选择组件
 * @method static string daterange(string $name, string $value, array $options = []) 日期区间组件
 * @method static string timerange(string $name, string $value, array $options = []) 时间区间组件
 * @method static string datetimerange(string $name, string $value, array $options = []) 日期时间区间组件
 * @method static string fieldlist(string $name, mixed $value, mixed $title = null, ?string $template = null, array $options = []) 字段列表组件
 * @method static string cxselect(string $url, array $names = [], array $values = [], array $options = []) 联动组件
 * @method static string selectRange(string $name, int|string $begin, int|string $end, mixed $selected = null, array $options = []) 选择数字区间
 * @method static string selectYear(string $name, int|string $begin, int|string $end, mixed $selected = null, array $options = []) 选择年
 * @method static string selectMonth(string $name, mixed $selected = null, array $options = [], string $format = '%m') 选择月
 * @method static string checkbox(string $name, mixed $value = '1', ?bool $checked = null, array $options = []) 单个复选框
 * @method static string checkboxs(string $name, array $list = [], mixed $checked = null, array $options = []) 一组复选框
 * @method static string radio(string $name, mixed $value = null, ?bool $checked = null, array $options = []) 单个单选框
 * @method static string radios(string $name, array $list = [], mixed $checked = null, array $options = []) 一组单选框
 * @method static string image(?string $name = null, ?string $value = null, array $inputAttr = [], array|bool $uploadAttr = [], array|bool $chooseAttr = [], array|bool $previewAttr = []) 上传图片组件
 * @method static string images(?string $name = null, ?string $value = null, array $inputAttr = [], array|bool $uploadAttr = [], array|bool $chooseAttr = [], array|bool $previewAttr = []) 上传图片组件(多图)
 * @method static string upload(?string $name = null, ?string $value = null, array $inputAttr = [], array|bool $uploadAttr = [], array|bool $chooseAttr = [], array|bool $previewAttr = []) 上传文件组件
 * @method static string uploads(?string $name = null, ?string $value = null, array $inputAttr = [], array|bool $uploadAttr = [], array|bool $chooseAttr = [], array|bool $previewAttr = []) 上传文件组件(多文件)
 * @method static string button(?string $value = null, array $options = []) 表单button
 */
class Form
{
    /**
     * 静态魔术转发
     */
    public static function __callStatic(string $name, array $arguments): mixed
    {
        return FormBuilder::instance()->{$name}(...$arguments);
    }
}

/**
 * 表单元素生成器
 */
class FormBuilder
{
    protected array $csrfToken = ['name' => '__token__'];
    protected array $labels = [];
    protected array $skipValueTypes = ['file', 'password', 'checkbox', 'radio'];
    protected bool $escapeHtml = true;

    protected static ?self $instance = null;

    /**
     * 获取单例
     */
    public static function instance(array $options = []): static
    {
        return static::$instance ??= new static($options);
    }

    public function __construct(array $options = [])
    {
        // 可预留初始化配置
    }

    /**
     * 设置是否全局转义
     */
    public function setEscapeHtml(bool $escape): self
    {
        $this->escapeHtml = $escape;
        return $this;
    }

    /**
     * 安全转义HTML值
     */
    public function escape(mixed $value): string
    {
        if (is_array($value) || $value instanceof JsonSerializable) {
            $value = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } elseif ($value instanceof Stringable) {
            $value = (string)$value;
        } elseif ($value === null) {
            $value = '';
        }

        if (!$this->escapeHtml) {
            return (string)$value;
        }

        return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * 辅助工具：安全追加 class，避免重复与臃肿的 stripos 嵌套
     */
    protected function addClass(array &$options, string ...$classes): void
    {
        $currentClasses = array_filter(explode(' ', (string)($options['class'] ?? '')));
        foreach ($classes as $classStr) {
            foreach (explode(' ', $classStr) as $c) {
                if ($c !== '' && !in_array($c, $currentClasses, true)) {
                    $currentClasses[] = $c;
                }
            }
        }
        $options['class'] = implode(' ', $currentClasses);
    }

    /**
     * 辅助工具：去除特殊字符以生成合规的 DOM ID/Key
     */
    protected function cleanDomName(?string $name): string
    {
        return str_replace(['[', ']', '.'], '', (string)$name);
    }

    /**
     * 国际化多语言翻译包装 (防止在非TP环境下直接报错)
     */
    protected function trans(string $text): string
    {
        return function_exists('__') ? (string)__($text) : $text;
    }

    /**
     * 生成Token
     */
    public function token(string $name = '__token__', string $type = 'md5'): string
    {
        return function_exists('token') ? (string)token($name, $type) : '';
    }

    /**
     * 生成Label标签
     */
    public function label(string $name, mixed $value = null, array $options = []): string
    {
        $this->labels[] = $name;
        $raw = !empty($options['raw']);
        unset($options['raw']);

        $optionsHtml = $this->attributes($options);
        $content = $raw ? (string)($value ?? '') : $this->escape($this->formatLabel($name, $value));
        $nameAttr = $this->escape($name);

        return '<label for="' . $nameAttr . '"' . $optionsHtml . '>' . $content . '</label>';
    }

    protected function formatLabel(string $name, mixed $value): string
    {
        return (string)($value ?: ucwords(str_replace('_', ' ', $name)));
    }

    /**
     * 生成文本框(按类型)
     */
    public function input(string $type, string $name, mixed $value = null, array $options = []): string
    {
        $options['name'] ??= $name;
        $id = $this->getIdAttribute($name, $options);

        if (!in_array($type, $this->skipValueTypes, true)) {
            $value = $this->getValueAttribute($name, $value);
            $this->addClass($options, 'form-control');
        }

        $options['value'] = is_bool($value) ? ($value ? '1' : '') : ($value ?? '');
        $options['type'] = $type;
        $options['id'] = $id;

        return '<input' . $this->attributes($options) . '>';
    }

    public function text(string $name, mixed $value = null, array $options = []): string
    {
        return $this->input('text', $name, $value, $options);
    }

    public function password(string $name, array $options = []): string
    {
        return $this->input('password', $name, '', $options);
    }

    public function hidden(string $name, mixed $value = null, array $options = []): string
    {
        return $this->input('hidden', $name, $value, $options);
    }

    public function email(string $name, mixed $value = null, array $options = []): string
    {
        return $this->input('email', $name, $value, $options);
    }

    public function url(string $name, mixed $value = null, array $options = []): string
    {
        return $this->input('url', $name, $value, $options);
    }

    public function file(string $name, array $options = []): string
    {
        return $this->input('file', $name, null, $options);
    }

    /**
     * 生成多行文本框
     */
    public function textarea(string $name, mixed $value = null, array $options = []): string
    {
        $options['name'] ??= $name;
        $options = $this->setTextAreaSize($options);
        $options['id'] = $this->getIdAttribute($name, $options);

        $value = (string)$this->getValueAttribute($name, $value);
        unset($options['size']);

        $this->addClass($options, 'form-control');
        $attrHtml = $this->attributes($options);

        return '<textarea' . $attrHtml . '>' . $this->escape($value) . '</textarea>';
    }

    public function editor(string $name, mixed $value = null, array $options = []): string
    {
        $this->addClass($options, 'editor');
        return $this->textarea($name, $value, $options);
    }

    protected function setTextAreaSize(array $options): array
    {
        if (isset($options['size'])) {
            return $this->setQuickTextAreaSize($options);
        }
        $options['cols'] ??= 50;
        $options['rows'] ??= 5;
        return $options;
    }

    protected function setQuickTextAreaSize(array $options): array
    {
        $segments = explode('x', (string)$options['size']);
        return array_merge($options, [
            'cols' => ($segments[0] !== '') ? $segments[0] : 50,
            'rows' => ($segments[1] ?? '') !== '' ? $segments[1] : 5,
        ]);
    }

    /**
     * 生成滑块
     */
    public function slider(string $name, int|float|string $min, int|float|string $max, int|float|string $step, mixed $value = null, array $options = []): string
    {
        $options = array_merge($options, [
            'data-slider-min'   => $min,
            'data-slider-max'   => $max,
            'data-slider-step'  => $step,
            'data-slider-value' => (string)($value ?? ''),
        ]);
        $this->addClass($options, 'slider form-control');
        return $this->input('text', $name, $value !== null ? (string)$value : null, $options);
    }

    /**
     * 生成下拉列表框
     */
    public function select(string $name, array $list = [], mixed $selected = null, array $options = []): string
    {
        $selected = $this->getValueAttribute($name, $selected);
        $options['id'] = $this->getIdAttribute($name, $options);
        $options['name'] ??= $name;

        $html = [];
        foreach ($list as $value => $display) {
            $html[] = $this->getSelectOption($display, (string)$value, $selected);
        }

        $this->addClass($options, 'form-control');
        $attrHtml = $this->attributes($options);
        $optionsHtml = implode('', $html);

        return "<select{$attrHtml}>{$optionsHtml}</select>";
    }

    public function selects(string $name, array $list = [], mixed $selected = null, array $options = []): string
    {
        $options[] = 'multiple';
        return $this->select($name, $list, $selected, $options);
    }

    public function selectpicker(string $name, array $list = [], mixed $selected = null, array $options = []): string
    {
        $this->addClass($options, 'selectpicker');
        return $this->select($name, $list, $selected, $options);
    }

    public function selectpickers(string $name, array $list = [], mixed $selected = null, array $options = []): string
    {
        $options[] = 'multiple';
        return $this->selectpicker($name, $list, $selected, $options);
    }

    /**
     * 生成动态下拉列表
     */
    public function selectpage(string $name, mixed $value, string $url, ?string $field = null, ?string $primaryKey = null, array $options = []): string
    {
        $options = array_merge($options, [
            'data-source'      => $url,
            'data-field'       => $field ?: 'name',
            'data-primary-key' => $primaryKey ?: 'id',
        ]);
        $this->addClass($options, 'selectpage');
        return $this->text($name, (string)$value, $options);
    }

    public function selectpages(string $name, mixed $value, string $url, ?string $field = null, ?string $primaryKey = null, array $options = []): string
    {
        $options['data-multiple'] = 'true';
        return $this->selectpage($name, $value, $url, $field, $primaryKey, $options);
    }

    /**
     * 生成城市选择框
     */
    public function citypicker(string $name, mixed $value, array $options = []): string
    {
        $options['data-toggle'] = 'city-picker';
        return "<div class='control-relative'>" . $this->text($name, (string)$value, $options) . '</div>';
    }

    /**
     * 生成 switch 开关组件
     */
    public function switcher(string $name, mixed $value, array $options = []): string
    {
        $domname = $this->cleanDomName($name);
        $domnameAttr = $this->escape($domname);
        $btn = $this->hidden($name, (string)$value, ['id' => "c-{$domname}"]);

        $yes = (string)($options['yes'] ?? 1);
        $no  = (string)($options['no'] ?? 0);

        $disabled = !empty($options['disabled']) || in_array('disabled', $options, true) ? 'disabled' : '';
        $color = $this->escape($options['color'] ?? 'success');

        unset($options['yes'], $options['no'], $options['color'], $options['disabled']);

        $attr = $this->attributes($options);
        $yesAttr = $this->escape($yes);
        $noAttr = $this->escape($no);
        $valStr = (string)$value;

        if (in_array($valStr, [$yes, $no], true)) {
            $grayClass = ($valStr === $yes) ? '' : 'fa-flip-horizontal text-gray';
            $innerElement = "<i class=\"fa fa-toggle-on text-{$color} {$grayClass} fa-2x\"></i>";
        } else {
            $title = $this->escape($this->trans('Status unknown, please manually change the status'));
            $innerElement = "<span class=\"switcher-unknown-val\" data-toggle=\"tooltip\" title=\"{$title}\"><i class=\"fa fa-question-circle text-warning\"></i></span>";
        }

        return <<<HTML
{$btn}
<a href="javascript:;" data-toggle="switcher" class="btn-switcher {$disabled}" data-input-id="c-{$domnameAttr}" data-yes="{$yesAttr}" data-no="{$noAttr}" {$attr}>{$innerElement}</a>
HTML;
    }

    public function datepicker(string $name, mixed $value, array $options = []): string
    {
        $options = array_merge(['data-date-format' => 'YYYY-MM-DD'], $options);
        $value = is_numeric($value) ? date('Y-m-d', (int)$value) : $value;
        return $this->datetimepicker($name, $value, $options);
    }

    public function timepicker(string $name, mixed $value, array $options = []): string
    {
        $options = array_merge(['data-date-format' => 'HH:mm:ss'], $options);
        $value = is_numeric($value) ? date('H:i:s', (int)$value) : $value;
        return $this->datetimepicker($name, $value, $options);
    }

    public function datetimepicker(string $name, mixed $value, array $options = []): string
    {
        $defaults = [
            'data-date-format'      => 'YYYY-MM-DD HH:mm:ss',
            'data-use-current'      => 'true',
            'data-date-use-current' => 'true',
        ];
        $value = is_numeric($value) ? date('Y-m-d H:i:s', (int)$value) : (string)$value;
        $options = array_merge($defaults, $options);
        $this->addClass($options, 'datetimepicker');
        return $this->text($name, $value, $options);
    }

    public function daterange(string $name, mixed $value, array $options = []): string
    {
        $defaults = ['data-locale' => ['format' => 'YYYY-MM-DD']];
        return $this->datetimerange($name, $value, array_merge($defaults, $options));
    }

    public function timerange(string $name, mixed $value, array $options = []): string
    {
        $defaults = [
            'data-locale'                  => ['format' => 'HH:mm:ss'],
            'data-ranges'                  => [],
            'data-show-custom-range-label' => 'false',
            'data-time-picker'             => 'true',
        ];
        return $this->datetimerange($name, $value, array_merge($defaults, $options));
    }

    public function datetimerange(string $name, mixed $value, array $options = []): string
    {
        $defaults = ['data-locale' => ['format' => 'YYYY-MM-DD HH:mm:ss']];
        $options = array_merge($defaults, $options);
        $this->addClass($options, 'datetimerange');
        return $this->text($name, $value, $options);
    }

    /**
     * 生成字段列表组件
     */
    public function fieldlist(string $name, mixed $value, mixed $title = null, ?string $template = null, array $options = []): string
    {
        $append = $this->escape($this->trans('Append'));
        $templateAttr = $template ? ' data-template="' . $this->escape($template) . '"' : '';
        $attributes = $this->attributes($options);

        $title = $title ?? [$this->trans('Key'), $this->trans('Value')];
        $ins = implode("\n", array_map(fn ($v) => '<ins>' . $this->escape($v) . '</ins>', (array)$title));

        $valStr = is_array($value) ? json_encode($value, JSON_UNESCAPED_UNICODE) : (string)$value;
        $valEscaped = $this->escape($valStr);
        $nameAttr = $this->escape($name);

        return <<<HTML
<dl class="fieldlist" data-name="{$nameAttr}"{$templateAttr} {$attributes}>
    <dd>{$ins}</dd>
    <dd><a href="javascript:;" class="btn btn-sm btn-success btn-append"><i class="fa fa-plus"></i> {$append}</a></dd>
    <textarea name="{$nameAttr}" class="form-control hide" cols="30" rows="5">{$valEscaped}</textarea>
</dl>
HTML;
    }

    /**
     * 生成联动下拉列表
     */
    public function cxselect(string $url, array $names = [], array $values = [], array $options = []): string
    {
        $classes = [];
        $cxselect = [];
        $attributes = $this->attributes($options);

        foreach (array_values((array)$names) as $index => $name) {
            $level = count($classes) + 1;
            $class = "cxselect-{$level}";
            $classes[] = $class;

            $selectValue = $values[$name] ?? ($values[$index] ?? '');
            $selectValue = $this->escape($selectValue);
            $fieldName = $this->escape($name);
            $separator = str_contains($url, '?') ? '&' : '?';
            $dataUrl = $this->escape($url . $separator . 'level=' . $level . '&name=' . rawurlencode((string)$name));

            $cxselect[] = "<select class=\"{$class} form-control\" name=\"{$fieldName}\" data-value=\"{$selectValue}\" data-url=\"{$dataUrl}\" {$attributes}></select>";
        }

        $cxselectHtml = implode("\n", $cxselect);
        $selects = implode(',', $classes);

        return <<<HTML
<div class="form-inline" data-toggle="cxselect" data-selects="{$selects}">
{$cxselectHtml}
</div>
HTML;
    }

    public function selectRange(string $name, int|string $begin, int|string $end, mixed $selected = null, array $options = []): string
    {
        $range = range($begin, $end);
        return $this->select($name, array_combine($range, $range), $selected, $options);
    }

    public function selectYear(string $name, int|string $begin, int|string $end, mixed $selected = null, array $options = []): string
    {
        return $this->selectRange($name, $begin, $end, $selected, $options);
    }

    public function selectMonth(string $name, mixed $selected = null, array $options = [], string $format = '%m'): string
    {
        $months = [];
        $year = (int)date('Y');
        $map = [
            '%Y' => 'Y', '%y' => 'y', '%m' => 'm', '%d' => 'd', '%e' => 'j',
            '%H' => 'H', '%I' => 'h', '%M' => 'i', '%S' => 's', '%p' => 'A',
            '%B' => 'F', '%b' => 'M', '%A' => 'l', '%a' => 'D', '%w' => 'w',
            '%u' => 'N', '%j' => 'z', '%%' => '%',
        ];
        $phpFormat = strtr($format, $map);
        foreach (range(1, 12) as $month) {
            $months[$month] = date($phpFormat, mktime(0, 0, 0, $month, 1, $year));
        }
        return $this->select($name, $months, $selected, $options);
    }

    public function getSelectOption(mixed $display, string $value, mixed $selected): string
    {
        if (is_array($display)) {
            return $this->optionGroup($display, $value, $selected);
        }
        return $this->option((string)$display, $value, $selected);
    }

    protected function optionGroup(array $list, string $label, mixed $selected): string
    {
        $html = [];
        foreach ($list as $value => $display) {
            $html[] = $this->option((string)$display, (string)$value, $selected);
        }
        return '<optgroup label="' . $this->escape($label) . '">' . implode('', $html) . '</optgroup>';
    }

    protected function option(string $display, string $value, mixed $selected): string
    {
        $options = [
            'value'    => $value,
            'selected' => $this->getSelectedValue($value, $selected),
        ];
        return '<option' . $this->attributes($options) . '>' . $this->escape($display) . '</option>';
    }

    protected function getSelectedValue(string $value, mixed $selected): ?string
    {
        if (is_array($selected)) {
            return in_array($value, array_map('strval', $selected), true) ? 'selected' : null;
        }
        return ((string)$value === (string)$selected) ? 'selected' : null;
    }

    public function checkbox(string $name, mixed $value = 1, ?bool $checked = null, array $options = []): string
    {
        if ($checked) {
            $options['checked'] = 'checked';
        }
        return $this->input('checkbox', $name, (string)$value, $options);
    }

    public function checkboxs(string $name, array $list = [], mixed $checked = null, array $options = []): string
    {
        $html = [];
        $checked = is_null($checked) ? [] : (is_array($checked) ? $checked : explode(',', (string)$checked));
        $checked = array_map('strval', $checked);

        foreach ($list as $k => $v) {
            $itemOptions = array_merge($options, ['id' => "{$name}-{$k}"]);
            $input = $this->checkbox("{$name}[{$k}]", (string)$k, in_array((string)$k, $checked, true), $itemOptions);
            // raw = true 免于嵌套转义
            $html[] = $this->label("{$name}-{$k}", $input . ' ' . $this->escape($v), ['raw' => true]);
        }
        return '<div class="checkbox">' . implode(' ', $html) . '</div>';
    }

    public function radio(string $name, mixed $value = null, ?bool $checked = null, array $options = []): string
    {
        $value ??= $name;
        if ($checked) {
            $options['checked'] = 'checked';
        }
        return $this->input('radio', $name, (string)$value, $options);
    }

    public function radios(string $name, array $list = [], mixed $checked = null, array $options = []): string
    {
        $html = [];
        if ($checked === null) {
            $checked = [key($list) !== null ? (string)key($list) : ''];
        } else {
            $checked = is_array($checked) ? array_map('strval', $checked) : explode(',', (string)$checked);
        }

        foreach ($list as $k => $v) {
            $itemOptions = array_merge($options, ['id' => "{$name}-{$k}"]);
            $input = $this->radio($name, (string)$k, in_array((string)$k, $checked, true), $itemOptions);
            $html[] = $this->label("{$name}-{$k}", $input . ' ' . $this->escape($v), ['raw' => true]);
        }
        return '<div class="radio">' . implode(' ', $html) . '</div>';
    }

    public function image(?string $name = null, mixed $value = null, array $inputAttr = [], array|bool $uploadAttr = [], array|bool $chooseAttr = [], array|bool $previewAttr = []): string
    {
        $default = ['data-mimetype' => 'image/gif,image/jpeg,image/png,image/jpg,image/bmp'];
        $uploadAttr = is_array($uploadAttr) ? array_merge($default, $uploadAttr) : $uploadAttr;
        $chooseAttr = is_array($chooseAttr) ? array_merge($default, $chooseAttr) : $chooseAttr;
        return $this->uploader($name, $value, $inputAttr, $uploadAttr, $chooseAttr, $previewAttr);
    }

    public function images(?string $name = null, mixed $value = null, array $inputAttr = [], array|bool $uploadAttr = [], array|bool $chooseAttr = [], array|bool $previewAttr = []): string
    {
        $default = [
            'data-multiple' => 'true',
            'data-mimetype' => 'image/gif,image/jpeg,image/png,image/jpg,image/bmp',
        ];
        $uploadAttr = is_array($uploadAttr) ? array_merge($default, $uploadAttr) : $uploadAttr;
        $chooseAttr = is_array($chooseAttr) ? array_merge($default, $chooseAttr) : $chooseAttr;
        return $this->uploader($name, $value, $inputAttr, $uploadAttr, $chooseAttr, $previewAttr);
    }

    public function upload(?string $name = null, mixed $value = null, array $inputAttr = [], array|bool $uploadAttr = [], array|bool $chooseAttr = [], array|bool $previewAttr = []): string
    {
        return $this->uploader($name, $value, $inputAttr, $uploadAttr, $chooseAttr, $previewAttr);
    }

    public function uploads(?string $name = null, mixed $value = null, array $inputAttr = [], array|bool $uploadAttr = [], array|bool $chooseAttr = [], array|bool $previewAttr = []): string
    {
        $default = ['data-multiple' => 'true'];
        $uploadAttr = is_array($uploadAttr) ? array_merge($default, $uploadAttr) : $uploadAttr;
        $chooseAttr = is_array($chooseAttr) ? array_merge($default, $chooseAttr) : $chooseAttr;
        return $this->uploader($name, $value, $inputAttr, $uploadAttr, $chooseAttr, $previewAttr);
    }

    protected function uploader(?string $name = null, mixed $value = null, array $inputAttr = [], array|bool $uploadAttr = [], array|bool $chooseAttr = [], array|bool $previewAttr = []): string
    {
        $domname = $this->cleanDomName($name);
        $domnameAttr = $this->escape($domname);

        $upload = $uploadAttr !== false;
        $choose = $chooseAttr !== false;
        $preview = $previewAttr !== false;

        $baseUploadOptions = [
            'id'            => "faupload-{$domname}",
            'class'         => 'btn btn-danger faupload',
            'data-input-id' => "c-{$domname}",
            'raw'           => true,
        ];
        $baseChooseOptions = [
            'id'            => "fachoose-{$domname}",
            'class'         => 'btn btn-danger fachoose',
            'data-input-id' => "c-{$domname}",
            'raw'           => true,
        ];

        if ($preview) {
            $baseUploadOptions['data-preview-id'] = "p-{$domname}";
            $baseChooseOptions['data-preview-id'] = "p-{$domname}";
        }

        $uploadBtn = $upload ? $this->button('<i class="fa fa-upload"></i> ' . $this->trans('Upload'), array_merge($baseUploadOptions, is_array($uploadAttr) ? $uploadAttr : [])) : '';
        $chooseBtn = $choose ? $this->button('<i class="fa fa-list"></i> ' . $this->trans('Choose'), array_merge($baseChooseOptions, is_array($chooseAttr) ? $chooseAttr : [])) : '';

        $previewArea = '';
        if ($preview) {
            $previewAttrHtml = $this->attributes(is_array($previewAttr) ? $previewAttr : []);
            $previewArea = '<ul class="row list-inline faupload-preview" id="p-' . $domnameAttr . '" ' . $previewAttrHtml . '></ul>';
        }

        $input = $this->text($name, $value, array_merge(['size' => 50, 'id' => "c-{$domname}"], $inputAttr));

        return <<<HTML
<div class="input-group">
    {$input}
    <div class="input-group-addon no-border no-padding">
        <span>{$uploadBtn}</span>                  
        <span>{$chooseBtn}</span>
    </div>
    <span class="msg-box n-right" for="c-{$domnameAttr}"></span>
</div>
{$previewArea}
HTML;
    }

    /**
     * 生成按钮（内容默认转义；确需输出 HTML 图标等内容时显式传 ['raw' => true]）
     */
    public function button(mixed $value = null, array $options = []): string
    {
        $raw = !empty($options['raw']);
        unset($options['raw']);
        $options['type'] ??= 'button';
        $content = $raw ? (string)$value : $this->escape($value);

        return '<button' . $this->attributes($options) . '>' . $content . '</button>';
    }

    public function getIdAttribute(string $name, array $attributes): ?string
    {
        if (array_key_exists('id', $attributes)) {
            return $attributes['id'];
        }
        return in_array($name, $this->labels, true) ? $name : null;
    }

    public function getValueAttribute(?string $name, mixed $value = null): mixed
    {
        return $value;
    }

    /**
     * 数组拼接转换为 HTML 属性字符串
     */
    public function attributes(array $attributes): string
    {
        $html = [];
        foreach ($attributes as $key => $value) {
            $element = $this->attributeElement($key, $value);
            if ($element !== null) {
                $html[] = $element;
            }
        }
        return !empty($html) ? ' ' . implode(' ', $html) : '';
    }

    protected function attributeElement(mixed $key, mixed $value): ?string
    {
        if (is_numeric($key)) {
            $key = $value;
        }

        $keyString = is_scalar($key) || $key instanceof Stringable ? (string)$key : '';
        // 属性名白名单校验：防止空格、/、= 等字符拆分出额外的事件属性（XSS）
        if (!preg_match('/^[a-zA-Z_:][a-zA-Z0-9:._-]*$/D', $keyString)) {
            return null;
        }

        if (is_bool($value)) {
            $value = $value ? $keyString : null;
        }

        if ($value === null) {
            return null;
        }

        if (is_array($value) || $value instanceof JsonSerializable) {
            $value = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } elseif ($value instanceof Stringable) {
            $value = (string)$value;
        }

        // 属性值强制开启二次编码并替换非法 UTF-8，避免预编码实体在 DOM 中被还原为攻击载荷
        $valEscaped = htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        return $keyString . '="' . $valEscaped . '"';
    }
}

/**
 * 数组工具类
 */
class Arr
{
    public static function accessible(mixed $value): bool
    {
        return is_array($value) || $value instanceof ArrayAccess;
    }

    public static function exists(mixed $array, string|int $key): bool
    {
        if ($array instanceof ArrayAccess) {
            return $array->offsetExists($key);
        }
        return is_array($array) && array_key_exists($key, $array);
    }

    public static function get(mixed $array, ?string $key, mixed $default = null): mixed
    {
        if (!static::accessible($array)) {
            return $default;
        }
        if ($key === null) {
            return $array;
        }
        if (static::exists($array, $key)) {
            return $array[$key];
        }

        foreach (explode('.', $key) as $segment) {
            if (static::accessible($array) && static::exists($array, $segment)) {
                $array = $array[$segment];
            } else {
                return $default;
            }
        }
        return $array;
    }

    public static function except(array $array, array|string $keys): array
    {
        static::forget($array, $keys);
        return $array;
    }

    public static function forget(array &$array, array|string $keys): void
    {
        $original = &$array;
        $keys = (array)$keys;
        if (empty($keys)) {
            return;
        }

        foreach ($keys as $key) {
            if (static::exists($array, $key)) {
                unset($array[$key]);
                continue;
            }
            $parts = explode('.', (string)$key);
            $array = &$original;
            while (count($parts) > 1) {
                $part = array_shift($parts);
                if (isset($array[$part]) && is_array($array[$part])) {
                    $array = &$array[$part];
                } else {
                    continue 2;
                }
            }
            unset($array[array_shift($parts)]);
        }
    }
}

// 兼容全局函数定义
if (!function_exists('fast\array_get')) {
    function array_get(mixed $array, ?string $key, mixed $default = null): mixed
    {
        return Arr::get($array, $key, $default);
    }
}

if (!function_exists('fast\e')) {
    function e(mixed $value): string
    {
        return FormBuilder::instance()->escape($value);
    }
}

if (!function_exists('fast\array_except')) {
    function array_except(array $array, array|string $keys): array
    {
        return Arr::except($array, $keys);
    }
}
