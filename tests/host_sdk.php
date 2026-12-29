<?php
// Host-only SDK field names. Native checks use the actual firmware classes.
if(!class_exists('GCompAlignDef',false)){class GCompAlignDef {const base_halign='base_halign'; const base_id='base_id'; const base_to_prev='base_to_prev'; const base_valign='base_valign'; const halign='halign'; const use_base_height='use_base_height'; const use_base_width='use_base_width'; const valign='valign'; const x='x'; const y='y';}}
if(!class_exists('GCompFocusableDef',false)){class GCompFocusableDef {const background_url='background_url'; const sel_margins='sel_margins';}}
if(!class_exists('GCompGeometryDef',false)){class GCompGeometryDef {const align_def='align_def'; const h='h'; const w='w';}}
if(!class_exists('GCompImageDef',false)){class GCompImageDef {const alpha='alpha'; const keep_aspect_ratio='keep_aspect_ratio'; const load_failed_url='load_failed_url'; const low_quality_url='low_quality_url'; const mix_alpha='mix_alpha'; const mix_color='mix_color'; const not_loaded_url='not_loaded_url'; const upscale_enabled='upscale_enabled'; const url='url';}}
if(!class_exists('GCompPanelDef',false)){class GCompPanelDef {const children='children';}}
if(!class_exists('GCompRectDef',false)){class GCompRectDef {const color='color';}}
if(!class_exists('GCompTtfLabelDef',false)){class GCompTtfLabelDef {const fit='fit'; const font_face='font_face'; const font_size='font_size'; const halign='halign'; const text='text'; const text_color='text_color'; const valign='valign';}}
if(!class_exists('GCompVariantDef',false)){class GCompVariantDef {const geom_def='geom_def'; const props='props'; const ref_id='ref_id';}}
if(!class_exists('GComponentDef',false)){class GComponentDef {const extra_variant_defs='extra_variant_defs'; const focusable_def='focusable_def'; const geom_def='geom_def'; const id='id'; const kind='kind'; const margins_def='margins_def'; const options='options'; const specific_def='specific_def';}}
if(!class_exists('GuiAction',false)){class GuiAction {const data='data'; const handler_string_id='handler_string_id';}}
if(!class_exists('PluginRowsInfo',false)){class PluginRowsInfo {const bg_poster_mode='bg_poster_mode'; const bg_url='bg_url'; const folder_key='folder_key'; const info_defs='info_defs'; const item_id='item_id'; const mask_url='mask_url'; const nl_bg_url='nl_bg_url'; const playback_urls='playback_urls';}}
if(!class_exists('PluginUpdateRowsInfoActionData',false)){class PluginUpdateRowsInfoActionData {const clear_cache='clear_cache'; const invalidate_cache='invalidate_cache'; const info='info'; const post_action='post_action';}}
if(!defined('GCOMP_OPT_NO_CLIP'))define('GCOMP_OPT_NO_CLIP',0);
if(!defined('GCOMP_OPT_PREPAINT'))define('GCOMP_OPT_PREPAINT',0);
if(!defined('GCOMP_OPT_TTF_COMPACT_HEIGHT'))define('GCOMP_OPT_TTF_COMPACT_HEIGHT',0);
if(!defined('GCOMP_OPT_TTF_LAYOUT_FIX'))define('GCOMP_OPT_TTF_LAYOUT_FIX',0);
if(!defined('GCOMP_TEXT_FIT_APPEND_ELLIPSIS'))define('GCOMP_TEXT_FIT_APPEND_ELLIPSIS',0);

if(!defined('GCOMPONENT_IMAGE'))define('GCOMPONENT_IMAGE','image');
if(!defined('GCOMPONENT_PANEL'))define('GCOMPONENT_PANEL','panel');
if(!defined('GCOMPONENT_RECT'))define('GCOMPONENT_RECT','rect');
if(!defined('GCOMPONENT_TTF_LABEL'))define('GCOMPONENT_TTF_LABEL','ttf_label');
if(!defined('PLUGIN_UPDATE_ROWS_INFO_ACTION_ID'))define('PLUGIN_UPDATE_ROWS_INFO_ACTION_ID','plugin_update_rows_info');

foreach(array('CHANGE_BEHAVIOUR_ACTION_ID'=>'change_behaviour','PLUGIN_INVALIDATE_FOLDERS_ACTION_ID'=>'plugin_invalidate_folders','PLUGIN_REPLACE_PATH_ACTION_ID'=>'plugin_replace_path','RUN_DEFAULT_ACTION_ID'=>'run_default')as$k=>$v)if(!defined($k))define($k,$v);
if(!class_exists('ChangeBehaviourActionData',false)){class ChangeBehaviourActionData {const post_action='post_action';}}
if(!class_exists('PluginInvalidateFoldersActionData',false)){class PluginInvalidateFoldersActionData {const post_action='post_action';}}
if(!class_exists('PluginReplacePathActionData',false)){class PluginReplacePathActionData {const post_action='post_action';}}
if(!class_exists('RunDefaultActionData',false)){class RunDefaultActionData {const post_action='post_action';}}
