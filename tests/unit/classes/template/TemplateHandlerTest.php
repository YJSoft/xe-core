<?php
require_once _XE_PATH_.'classes/file/FileHandler.class.php';
require_once _XE_PATH_.'classes/template/TemplateHandler.class.php';

class TemplateHandlerTest extends \Codeception\TestCase\Test
{
    var $prefix = '<?php if (!defined("__XE__")) exit();';

    static public function provider()
    {
        return array(
            // pipe cond
            array(
                '<a href="#" class="active"|cond="$cond > 10">Link</a>',
                '?><a href="#"<?php if($__Context->cond > 10){ ?> class="active"<?php } ?>>Link</a>'
            ),
            // cond
            array(
                '<a href="#">Link1</a><a href="#cond"><span cond="$cond">say, hello</span></a>',
                '?><a href="#">Link1</a><a href="#cond"><?php if((isset($__Context->cond) ? $__Context->cond : false)){ ?><span>say, hello</span><?php } ?></a>'
            ),
            // cond
            array(
                '<a href="#">Link1</a><a href="#cond" cond="$v==$k">Link2</a>',
                '?><a href="#">Link1</a><?php if($__Context->v==$__Context->k){ ?><a href="#cond">Link2</a><?php } ?>'
            ),
            // for loop
            array(
                '<ul><li loop="$i=0;$i<$len;$i++" class="sample"><a>Link</a></li></ul>',
                '?><ul><?php for($__Context->i=0;$__Context->i<$__Context->len;$__Context->i++){ ?><li class="sample"><a>Link</a></li><?php } ?></ul>'
            ),
            // foreach loop
            array(
                '<ul><li loop="$arr=>$key,$val" class="sample"><a>Link</a><ul><li loop="$arr2=>$key2,$val2"></li></ul></li></ul>',
                '?><ul><?php $__loop_tmp=$__Context->arr;if($__loop_tmp)foreach($__loop_tmp as $__Context->key=>$__Context->val){ ?><li class="sample"><a>Link</a><ul><?php $__loop_tmp=$__Context->arr2;if($__loop_tmp)foreach($__loop_tmp as $__Context->key2=>$__Context->val2){ ?><li></li><?php } ?></ul></li><?php } ?></ul>'
            ),
            // while loop
            array(
                '<ul><li loop="$item=get_loop_item()" class="sample"><a>Link</a></li></ul>',
                '?><ul><?php while($__Context->item=get_loop_item()){ ?><li class="sample"><a>Link</a></li><?php } ?></ul>'
            ),
            // <!--@if--> ~ <!--@end-->
            array(
                '<a>Link</a><!--@if($cond)--><strong>Hello, world</strong><!--@end--> <dummy />',
                '?><a>Link</a><?php if($__Context->cond){ ?><strong>Hello, world</strong><?php } ?> <dummy />'
            ),
            // <!--@if--> ~ <!--@endif-->
            array(
                '<a>Link</a><!--@if($cond)--><strong>Hello, {$world}</strong><!--@endif--><dummy />',
                '?><a>Link</a><?php if($__Context->cond){ ?><strong>Hello, <?php echo (isset($__Context->world) ? $__Context->world : \'\') ?></strong><?php } ?><dummy />'
            ),
            // <!--@if--> ~ <!--@else--> ~ <!--@endif-->
            array(
                '<a>Link</a><!--@if($cond)--><strong>Hello, world</strong><!--@else--><em>Wow</em><!--@endif--><dummy />',
                '?><a>Link</a><?php if($__Context->cond){ ?><strong>Hello, world</strong><?php }else{ ?><em>Wow</em><?php } ?><dummy />'
            ),
            // <!--@if--> ~ <!--@elseif--> ~ <!--@else--> ~ <!--@endif-->
            array(
                '<a>Link</a><!--@if($cond)--><strong>Hello, world</strong><!--@elseif($cond2)--><u>HaHa</u><!--@else--><em>Wow</em><!--@endif--><dummy />',
                '?><a>Link</a><?php if($__Context->cond){ ?><strong>Hello, world</strong><?php }elseif($__Context->cond2){ ?><u>HaHa</u><?php }else{ ?><em>Wow</em><?php } ?><dummy />'
            ),
            // <!--@for--> ~ <!--@endfor-->
            array(
                '<!--@for($i=0;$i<$len;$i++)--><li>Repeat this</li><!--@endfor-->',
                ' for($__Context->i=0;$__Context->i<$__Context->len;$__Context->i++){ ?><li>Repeat this</li><?php } ?>'
            ),
            // <!--@foreach--> ~ <!--@endforeach-->
            array(
                '<!--@foreach($arr as $key=>$val)--><li>item{$key} : {$val}</li><!--@endfor-->',
                ' if($__Context->arr)foreach($__Context->arr as $__Context->key=>$__Context->val){ ?><li>item<?php echo (isset($__Context->key) ? $__Context->key : \'\') ?> : <?php echo (isset($__Context->val) ? $__Context->val : \'\') ?></li><?php } ?>'
            ),
            // <!--@while--> ~ <!--@endwhile-->
            array(
                '<!--@while($item=$list->getItem())--><a href="{$v->link}">{$v->text}</a><!--@endwhile-->',
                ' while($__Context->item=$__Context->list->getItem()){ ?><a href="<?php echo (isset($__Context->v->link) ? $__Context->v->link : \'\') ?>"><?php echo (isset($__Context->v->text) ? $__Context->v->text : \'\') ?></a><?php } ?>'
            ),
            // <!--@switch--> ~ <!--@case--> ~ <!--@break--> ~ <!--@default --> ~ <!--@endswitch-->
            array(
                '<dummy /><!--@switch($var)--> <!--@case("A")--> A<!--@break--> <!--@case(\'B\')-->B<!--@break--><!--@default-->C<!--@endswitch--><dummy />',
                '?><dummy /><?php switch($__Context->var){ case "A": ?> A<?php break; case \'B\': ?>B<?php break; default : ?>C<?php } ?><dummy />'
            ),
            // invalid block statement
            array(
                '<dummy /><!--@xe($var)--><dummy />',
                '?><dummy /><dummy />'
            ),
            // {@ ...PHP_CODE...}
            array(
                '<before />{@$list_page = $page_no}<after />',
                '?><before /><?php $__Context->list_page = $__Context->page_no ?><after />'
            ),
            // %load_js_plugin
            array(
                '<dummy /><!--%load_js_plugin("ui")--><dummy />',
                '?><dummy /><!--#JSPLUGIN:ui--><?php Context::loadJavascriptPlugin(\'ui\'); ?><dummy />'
            ),
            // #include
            array(
                '<dummy /><!--#include("sample.html")--><div>This is another dummy</div>',
                '?><dummy /><?php echo $this->_v1_include(\'tests/unit/classes/template\',\'sample.html\'); ?><div>This is another dummy</div>'
            ),
            // <include target="file">
            array(
                '<dummy /><include target="../sample.html" /><div>This is another dummy</div>',
                '?><dummy /><?php echo $this->_v1_include(\'tests/unit/classes\',\'sample.html\'); ?><div>This is another dummy</div>'
            ),
            // <load target="../../modules/page/lang/lang.xml">
            array(
                '<dummy /><load target="../../../../modules/page/lang/lang.xml" /><dummy />',
                '?><dummy /><?php Context::loadLang(\'modules/page/lang\'); ?><dummy />'
            ),
            // <load target="style.css">
            array(
                '<dummy /><load target="css/style.css" /><dummy />',
                '?><dummy /><!--#Meta:tests/unit/classes/template/css/style.css--><?php Context::loadFile(array(\'tests/unit/classes/template/css/style.css\', \'\', \'\', \'\', array())); ?><dummy />'
            ),
            // <unload target="style.css">
            array(
                '<dummy /><unload target="css/style.css" /><dummy />',
                '?><dummy /><?php Context::unloadFile(\'tests/unit/classes/template/css/style.css\', \'\', \'\'); ?><dummy />'
            ),
            // <!--%import("../../modules/page/tpl/filter/insert_config.xml")-->
            array(
                '<dummy /><!--%import("../../../../modules/page/tpl/filter/insert_config.xml")--><dummy />',
                '?><dummy /><?php require_once(\'./classes/xml/XmlJsFilter.class.php\');$__xmlFilter=new XmlJsFilter(\'modules/page/tpl/filter\',\'insert_config.xml\');$__xmlFilter->compile(); ?><dummy />'
            ),
            // <!--%import("../script.js",type="body")-->
            array(
                '<dummy /><!--%import("../script.js",type="body")--><dummy />',
                '?><dummy /><!--#Meta:tests/unit/classes/script.js--><?php Context::loadFile(array(\'tests/unit/classes/script.js\', \'body\', \'\', \'\')); ?><dummy />'
            ),
            // <!--%unload("../script.js",type="body")-->
            array(
                '<dummy /><!--%unload("../script.js",type="body")--><dummy />',
                '?><dummy /><?php Context::unloadFile(\'tests/unit/classes/script.js\', \'body\'); ?><dummy />'
            ),
            // comment
            array(
                '<dummy_before /><!--// this is a comment--><dummy_after />',
                '?><dummy_before /><dummy_after />'
            ),
            // self-closing tag
            array(
                '<meta charset="utf-8" cond="$foo">',
                ' if((isset($__Context->foo) ? $__Context->foo : false)){ ?><meta charset="utf-8"><?php } ?>'
            ),
            // relative path1
            array(
                '<img src="http://xpressengine.com/xe.gif"><input type="image" src="../local.gif" />',
                '?><img src="http://xpressengine.com/xe.gif"><input type="image" src="/xe/tests/unit/classes/local.gif" />'
            ),
            // relative path2
            array(
                '<img src="http://xpressengine.com/xe.gif"><input type="image" src="../../../dir/local.gif" />',
                '?><img src="http://xpressengine.com/xe.gif"><input type="image" src="/xe/tests/dir/local.gif" />'
            ),
            // error case
            array(
                '<a href="{$layout_info->index_url}" cond="$layout_info->logo_image"><img src="{$layout_info->logo_image}" alt="logo" border="0" /></a>',
                ' if((isset($__Context->layout_info->logo_image) ? $__Context->layout_info->logo_image : false)){ ?><a href="<?php echo (isset($__Context->layout_info->index_url) ? $__Context->layout_info->index_url : \'\') ?>"><img src="<?php echo (isset($__Context->layout_info->logo_image) ? $__Context->layout_info->logo_image : \'\') ?>" alt="logo" border="0" /></a><?php } ?>'
            ),
            // error case - ignore stylesheets
            array(
                '<style>body{background-color:black}</style>',
                '?><style>body{background-color:black}</style>'
            ),
            // error case - ignore json
            array(
                '<script>var json = {hello:"world"};</script>',
                '?><script>var json = {hello:"world"};</script>'
            ),
            // error case - inline javascript
            array(
                '<form onsubmit="jQuery(this).find(\'input\').each(function(){if(this.title==this.value)this.value=\'\';}); return procFilter(this, insert_comment)"></form>',
                '?><form onsubmit="jQuery(this).find(\'input\').each(function(){if(this.title==this.value)this.value=\'\';}); return procFilter(this, insert_comment)"><input type="hidden" name="error_return_url" value="<?php echo escape(getRequestUriByServerEnviroment(), false); ?>" /><input type="hidden" name="act" value="<?php echo isset($__Context->act) ? $__Context->act : \'\'; ?>" /><input type="hidden" name="mid" value="<?php echo isset($__Context->mid) ? $__Context->mid : \'\'; ?>" /><input type="hidden" name="vid" value="<?php echo isset($__Context->vid) ? $__Context->vid : \'\'; ?>" /></form>'
            ),
            // issue 103
            array(
                '<load target="http://aaa.com/aaa.js" />',
                '?><!--#Meta:http://aaa.com/aaa.js--><?php Context::loadFile(array(\'http://aaa.com/aaa.js\', \'\', \'tests\', \'\')); ?>'
            ),
            // issue 135
            array(
                '<block loop="$_m_list_all=>$key,$val"><p>{$key}</p><div>34 Loop block {$val}</div></block>',
                ' $__loop_tmp=$__Context->_m_list_all;if($__loop_tmp)foreach($__loop_tmp as $__Context->key=>$__Context->val){ ?><p><?php echo (isset($__Context->key) ? $__Context->key : \'\') ?></p><div>34 Loop block <?php echo (isset($__Context->val) ? $__Context->val : \'\') ?></div><?php } ?>'
            ),
            // issue 136
            array(
                '<br cond="$var==\'foo\'" />bar',
                ' if($__Context->var==\'foo\'){ ?><br /><?php } ?>bar'
            ),
            // issue 188
            array(
                '<div cond="$ii < $nn" loop="$dummy => $k, $v">Hello, world!</div>',
                ' if($__Context->ii < $__Context->nn){ $__loop_tmp=$__Context->dummy;if($__loop_tmp)foreach($__loop_tmp as $__Context->k=>$__Context->v){ ?><div>Hello, world!</div><?php }} ?>'
            ),
            // issue 190
            array(
                '<div cond="!($i >= $n)" loop="$dummy => $k, $v">Hello, world!</div>',
                ' if(!($__Context->i >= $__Context->n)){ $__loop_tmp=$__Context->dummy;if($__loop_tmp)foreach($__loop_tmp as $__Context->k=>$__Context->v){ ?><div>Hello, world!</div><?php }} ?>'
            ),
            // issue 183
            array(
                '<table>38<thead><tr><th loop="$vvvls => $vvv">{$vvv}</th></tr></thead>'."\n".'<tbody><tr><td>C</td><td>D</td></tr></tbody></table>',
                '?><table>38<thead><tr><?php $__loop_tmp=$__Context->vvvls;if($__loop_tmp)foreach($__loop_tmp as $__Context->vvv){ ?><th><?php echo (isset($__Context->vvv) ? $__Context->vvv : \'\') ?></th><?php } ?></tr></thead>
<tbody><tr><td>C</td><td>D</td></tr></tbody></table>'
            ),
            // issue 512 - ignores <marquee>
            array(
                '<div class="topimgContex"><marquee direction="up" scrollamount="1" height="130" loop="infinity" behavior="lscro">{$lang->sl_show_topimgtext}</marquee></div>',
                '?><div class="topimgContex"><marquee direction="up" scrollamount="1" height="130" loop="infinity" behavior="lscro"><?php echo $__Context->lang->sl_show_topimgtext ?></marquee></div>'
            ),
            // issue 584
            array(
                '<img cond="$oBodex->display_extra_images[\'mobile\'] && $arr_extra && $arr_extra->bodex->mobile" src="./images/common/mobile.gif" title="mobile" alt="mobile" />',
                ' if($__Context->oBodex->display_extra_images[\'mobile\'] && $__Context->arr_extra && $__Context->arr_extra->bodex->mobile){ ?><img src="/xe/tests/unit/classes/template/images/common/mobile.gif" title="mobile" alt="mobile" /><?php } ?>'
            ),
            // issue 831
            array(
                "<li <!--@if(in_array(\$act, array(\n'dispNmsAdminGroupList',\n'dispNmsAdminInsertGroup',\n'dispNmsAdminGroupInfo',\n'dispNmsAdminDeleteGroup')))-->class=\"on\"<!--@endif-->>",
                '?><li <?php if(in_array($__Context->act, array(
\'dispNmsAdminGroupList\',
\'dispNmsAdminInsertGroup\',
\'dispNmsAdminGroupInfo\',
\'dispNmsAdminDeleteGroup\'))){ ?>class="on"<?php } ?>>'
            ),
            // issue 746
            array(
                '<img src="../myxe/xe/img.png" />',
                '?><img src="/xe/tests/unit/classes/myxe/xe/img.png" />'
            ),
            // issue 696
            array(
                '{@ eval(\'$val = $document_srl;\')}',
                '  eval(\'$__Context->val = $__Context->document_srl;\') ?>'
            ),
            // https://github.com/xpressengine/xe-core/issues/1510
            array(
                '<img cond="$foo->bar" src="../common/mobile.gif" />',
                ' if((isset($__Context->foo->bar) ? $__Context->foo->bar : false)){ ?><img src="/xe/tests/unit/classes/common/mobile.gif" /><?php } ?>'
            ),
            // https://github.com/xpressengine/xe-core/issues/1510
            array(
                '<img cond="$foo->bar > 100" alt="a!@#$%^&*()_-=[]{}?/" src="../common/mobile.gif" />',
                ' if($__Context->foo->bar > 100){ ?><img alt="a!@#$%^&*()_-=[]{}?/" src="/xe/tests/unit/classes/common/mobile.gif" /><?php } ?>'
            ),
            // https://github.com/xpressengine/xe-core/issues/1510
            array(
                '<img src="../common/mobile.gif" cond="$foo->bar" />',
                ' if((isset($__Context->foo->bar) ? $__Context->foo->bar : false)){ ?><img src="/xe/tests/unit/classes/common/mobile.gif" /><?php } ?>'
            ),
            // https://github.com/xpressengine/xe-core/issues/1510
            array(
                '<img class="tmp_class" cond="!$module_info->title" src="../img/common/blank.gif" />',
                ' if(!$__Context->module_info->title){ ?><img class="tmp_class" src="/xe/tests/unit/classes/img/common/blank.gif" /><?php } ?>'
            ),
            // https://github.com/xpressengine/xe-core/issues/1510
            array(
                '<img cond="$mi->title" class="tmp_class"|cond="$mi->use" src="../img/common/blank.gif" />',
                ' if((isset($__Context->mi->title) ? $__Context->mi->title : false)){ ?><img<?php if($__Context->mi->use){ ?> class="tmp_class"<?php } ?> src="/xe/tests/unit/classes/img/common/blank.gif" /><?php } ?>'
            ),
            array(
                '<input foo="bar" /> <img cond="$foo->bar" alt="alt"   src="../common/mobile.gif" />',
                '?><input foo="bar" /> <?php if((isset($__Context->foo->bar) ? $__Context->foo->bar : false)){ ?><img alt="alt"   src="/xe/tests/unit/classes/common/mobile.gif" /><?php } ?>'
            ),
            array(
                '<input foo="bar" />' . "\n" . '<input foo="bar" /> <img cond="$foo->bar" alt="alt"   src="../common/mobile.gif" />',
                '?><input foo="bar" />
<input foo="bar" /> <?php if((isset($__Context->foo->bar) ? $__Context->foo->bar : false)){ ?><img alt="alt"   src="/xe/tests/unit/classes/common/mobile.gif" /><?php } ?>'
            ),
            array(
                'asf <img src="{$foo->bar}" />',
                '?>asf <img src="<?php echo (isset($__Context->foo->bar) ? $__Context->foo->bar : \'\') ?>" />'
            ),
            array(
                '<img alt="" '.PHP_EOL.' src="../myxe/xe/img.png" />',
                '?><img alt="" ' . PHP_EOL . ' src="/xe/tests/unit/classes/myxe/xe/img.png" />'
            ),
            array(
                '<input>asdf src="../img/img.gif" asdf</input> <img alt="src" src="../myxe/xe/img.png" /> <input>asdf src="../img/img.gif" asdf</input>',
                '?><input>asdf src="../img/img.gif" asdf</input> <img alt="src" src="/xe/tests/unit/classes/myxe/xe/img.png" /> <input>asdf src="../img/img.gif" asdf</input>'
            ),
            array(
                '<input>asdf src="../img/img.gif" asdf</input>',
                '?><input>asdf src="../img/img.gif" asdf</input>'
            ),
            // autoescape
			array(
                '<config autoescape="on" />{$foo55}',
                ' $this->config->autoescape = true; echo ($this->config->autoescape ? escape((isset($__Context->foo55) ? $__Context->foo55 : \'\'), false) : ((isset($__Context->foo55) ? $__Context->foo55 : \'\'))) ?>'
            ),
            array(
                '<config autoescape="off" />{$foo56}',
                ' $this->config->autoescape = false; echo ($this->config->autoescape ? escape((isset($__Context->foo56) ? $__Context->foo56 : \'\'), false) : ((isset($__Context->foo56) ? $__Context->foo56 : \'\'))) ?>'
            ),
            array(
                '<config autoescape="on" />{$foo|auto}',
                ' $this->config->autoescape = true; echo ($this->config->autoescape ? escape((isset($__Context->foo) ? $__Context->foo : \'\'), false) : ((isset($__Context->foo) ? $__Context->foo : \'\'))) ?>'
            ),
            array(
                '<config autoescape="off" />{$foo|auto}',
                ' $this->config->autoescape = false; echo ($this->config->autoescape ? escape((isset($__Context->foo) ? $__Context->foo : \'\'), false) : ((isset($__Context->foo) ? $__Context->foo : \'\'))) ?>'
            ),
            array(
                '<config autoescape="off" />{$foo ? $foo : ""|auto}',
                ' $this->config->autoescape = false; echo ($this->config->autoescape ? escape($__Context->foo ? $__Context->foo : "", false) : ($__Context->foo ? $__Context->foo : "")) ?>'
            ),
            array(
                '<config autoescape="on" />{$foo|autoescape}',
                ' $this->config->autoescape = true; echo escape((isset($__Context->foo) ? $__Context->foo : \'\'), false) ?>'
            ),
            array(
                '<config autoescape="off" />{$foo|autoescape}',
                ' $this->config->autoescape = false; echo escape((isset($__Context->foo) ? $__Context->foo : \'\'), false) ?>'
            ),
            array(
                '<config autoescape="on" />{$foo|escape}',
                ' $this->config->autoescape = true; echo escape((isset($__Context->foo) ? $__Context->foo : \'\'), true) ?>'
            ),
            array(
                '<config autoescape="off" />{$foo|escape}',
                ' $this->config->autoescape = false; echo escape((isset($__Context->foo) ? $__Context->foo : \'\'), true) ?>'
            ),
            array(
                '<config autoescape="on" />{$foo|noescape}',
                ' $this->config->autoescape = true; echo (isset($__Context->foo) ? $__Context->foo : \'\') ?>'
            ),
            array(
                '<config autoescape="off"" />{$foo|noescape}',
                ' $this->config->autoescape = false; echo (isset($__Context->foo) ? $__Context->foo : \'\') ?>'
            ),
            // filters
            array(
                '<p>{$foo|escape}</p>',
                '?><p><?php echo escape((isset($__Context->foo) ? $__Context->foo : \'\'), true) ?></p>'
            ),
            array(
                '<p>{$foo|json}</p>',
                '?><p><?php echo json_encode($__Context->foo) ?></p>'
            ),
            array(
                '<p>{$foo|urlencode}</p>',
                '?><p><?php echo rawurlencode($__Context->foo) ?></p>'
            ),
            array(
                '<p>{$foo|lower|nl2br}</p>',
                '?><p><?php echo nl2br(strtolower($__Context->foo)) ?></p>'
            ),
            array(
                '<p>{$foo|join:/|upper}</p>',
                '?><p><?php echo strtoupper(implode(\'/\', $__Context->foo)) ?></p>'
            ),
            array(
                '<p>{$foo|join:\||upper}</p>',
                '?><p><?php echo strtoupper(implode(\'|\', $__Context->foo)) ?></p>'
            ),
            array(
                '<p>{$foo|join:$separator}</p>',
                '?><p><?php echo implode($__Context->separator, $__Context->foo) ?></p>'
            ),
            array(
                '<p>{$foo|strip}</p>',
                '?><p><?php echo strip_tags($__Context->foo) ?></p>'
            ),
            array(
                '<p>{$foo|strip:<br>}</p>',
                '?><p><?php echo strip_tags($__Context->foo, \'<br>\') ?></p>'
            ),
            array(
                '<p>{$foo|strip:$mytags}</p>',
                '?><p><?php echo strip_tags($__Context->foo, $__Context->mytags) ?></p>'
            ),
            array(
                '<p>{$foo|strip:myfunc($mytags)}</p>',
                '?><p><?php echo strip_tags($__Context->foo, myfunc($__Context->mytags)) ?></p>'
            ),
            array(
                '<p>{$foo|link}</p>',
                '?><p><?php echo \'<a href="\' . (escape((isset($__Context->foo) ? $__Context->foo : \'\'), false)) . \'">\' . (escape((isset($__Context->foo) ? $__Context->foo : \'\'), false)) . \'</a>\' ?></p>'
            ),
            array(
                '<p>{$foo|link:https://www.xpressengine.com}</p>',
                '?><p><?php echo \'<a href="\' . (escape(\'https://www.xpressengine.com\', false)) . \'">\' . (escape((isset($__Context->foo) ? $__Context->foo : \'\'), false)) . \'</a>\' ?></p>'
            ),
            array(
                '<p>{$foo|link:$url}</p>',
                '?><p><?php echo \'<a href="\' . (escape((isset($__Context->url) ? $__Context->url : \'\'), false)) . \'">\' . (escape((isset($__Context->foo) ? $__Context->foo : \'\'), false)) . \'</a>\' ?></p>'
            ),
            array(
                '<config autoescape="on" /><p>{$foo|link:$url}</p>',
                ' $this->config->autoescape = true; ?><p><?php echo \'<a href="\' . (escape((isset($__Context->url) ? $__Context->url : \'\'), false)) . \'">\' . (escape((isset($__Context->foo) ? $__Context->foo : \'\'), false)) . \'</a>\' ?></p>'
            ),
            // filters (reject malformed filters)
            array(
                '<p>{$foo|dafuq}</p>',
                '?><p><?php echo \'INVALID FILTER (dafuq)\' ?></p>'
            ),
            array(
                '<p>{$foo|4}</p>',
                '?><p><?php echo $__Context->foo|4 ?></p>'
            ),
            array(
                '<p>{$foo|a+7|lower}</p>',
                '?><p><?php echo strtolower($__Context->foo|a+7) ?></p>'
            ),
            array(
                '<p>{$foo|Filter}</p>',
                '?><p><?php echo $__Context->foo|Filter ?></p>'
            ),
            array(
                '<p>{$foo|filter++}</p>',
                '?><p><?php echo $__Context->foo|filter++ ?></p>'
            ),
            array(
                '<p>{$foo|filter:}</p>',
                '?><p><?php echo $__Context->foo|filter: ?></p>'
            ),
            array(
                '<p>{$foo|$bar}</p>',
                '?><p><?php echo $__Context->foo|$__Context->bar ?></p>'
            ),
            array(
                '<p>{$foo||bar}</p>',
                '?><p><?php echo $__Context->foo||bar ?></p>'
            ),
            array(
                '<p>{htmlspecialchars($var, ENT_COMPAT | ENT_HTML401)}</p>',
                '?><p><?php echo htmlspecialchars($__Context->var, ENT_COMPAT | ENT_HTML401) ?></p>'
            ),
            array(
                '<p>{$foo | $bar}</p>',
                '?><p><?php echo $__Context->foo | $__Context->bar ?></p>'
            ),
        );
    }

    /**
     * @dataProvider provider
     */
    public function testParse($tpl, $expected)
    {
        $template = new TemplateHandler(dirname(__FILE__), 'no_file.html');
        $this->assertSame($this->prefix . $expected, $template->parse($tpl));
    }

    public function testCompileDirect()
    {
        $template = &TemplateHandler::getInstance();
        $compiled = $template->compileDirect(dirname(__FILE__), 'sample.html');
        $__Context = (object)array('has_blog' => true);
        ob_start();
        eval('?>' . $compiled);
        $output = ob_get_clean();
        $this->assertTrue(strpos($output, "Taggon's blog") !== false);
        $this->assertTrue(strpos($output, '<!--#Meta://external.host/js.js-->') !== false);
    }
}
