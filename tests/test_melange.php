<?php
error_reporting(E_ALL);$plugin=$argv[1];$base=str_replace('\\','/',getenv('DUPLEX_TEST_TMP')?getenv('DUPLEX_TEST_TMP'):sys_get_temp_dir()).'/duplex-melange-'.getmypid();@mkdir($base,0700,true);putenv('FS_PREFIX='.$base);
$GLOBALS['mockCalls']=0;$GLOBALS['mockMeta']=array();
function mel_http_get($url,&$err,$connect=10,$total=30,$max=0,&$connected=null){$GLOBALS['mockCalls']++;$connected=true;$err='';return array(200,json_encode(array('meta'=>$GLOBALS['mockMeta'])));}
$GLOBALS['mockBatches']=array();
function mel_http_get_many($reqs){$GLOBALS['mockBatches'][]=array_keys($reqs);$out=array();foreach($reqs as$key=>$q){$m=$GLOBALS['mockMeta'];$m['id']=$m['imdb_id']=substr($key,strpos($key,':')+1);$m['type']=isset($GLOBALS['mockType'])?$GLOBALS['mockType']:substr($key,0,strpos($key,':'));$out[$key]=array(200,json_encode(array('meta'=>$m)),'',true,.01);}return $out;}
require $plugin.'/lib/ui_bootstrap.php';$checks=0;
function port_ok($v,$label){if(!$v)throw new Exception('FAIL '.$label);$GLOBALS['checks']++;}
function port_nodes($nodes,&$out){foreach($nodes as$n){$out[]=$n;foreach(array('children')as$k)if(isset($n['specific_def'][$k]))port_nodes($n['specific_def'][$k],$out);}}
$origin=preg_replace('~stremio/$~','',MEL_CAT_BASE);$bg='https://image.tmdb.org/t/p/w1280/FixtureBackground123.jpg';$logo='https://image.tmdb.org/t/p/w780/NativeTitleFixture123.png';
$card=array('name'=>'Название фильма','year'=>2025,'duration'=>120,'genres'=>array('Драма'),'ratings'=>'IMDb  7,2     •     КП  6,5     •     TMDb  7,1','bg'=>array($bg),'logo'=>$logo,'desc'=>'Описание фильма для проверки размещения и межстрочных интервалов.','cast'=>array(array('Имя актёра','','','1')),'tech'=>array('4k','hevc'),'sources'=>array('IMDB'=>'tt1234567'),'_native_id'=>'native-fixture');
$t=DuplexMelange::tile($card);$render=DuplexMelange::card($card);$same=mel_catv_card($t,true);
port_ok($render===$same,'actual imported card function supplies the complete image tuple');
port_ok($render['bg']===$origin.'poster-cache/card/v1/n/NativeTitleFixture123.png/FixtureBackground123.jpg?dune_image_cache=1','same server address as Melange');
$page=DuplexMelange::header($card);$flat=array();port_nodes($page['defs'],$flat);$texts=array();$images=array();foreach($flat as$n){$d=isset($n['specific_def'])?$n['specific_def']:array();if(isset($d['text']))$texts[]=$d['text'];if(isset($d['url']))$images[]=$d['url'];}
port_ok(!in_array($card['name'],$texts,true),'graphic title uses the Melange composed background without a duplicate text layer');
port_ok(strpos(json_encode($page),'duplex_title_cover')===false,'no separate Duplex title overlay competes with the imported output');
port_ok(strpos(json_encode($page),'#FFFFFF40')!==false,'actor names retain previous Duplex yellow');
port_ok(in_array('В ролях',$texts,true),'cast label remains the imported Melange label');
foreach(array('imdb','kp-orange-84','tmdb-rating')as$id)port_ok(in_array('plugin_file://%duplex%/a2/'.$id.'.png',$images,true),'rating logo '.$id);
port_ok(in_array('plugin_file://%duplex%/a2/tech-4k-outline.png',$images,true),'outline 4K technical image retained');
port_ok(!in_array('Режиссёр',$texts,true),'no extra old Duplex line mixed into the Melange block');
port_ok($GLOBALS['mockCalls']===0,'first focus does not perform metadata HTTP');
port_ok(!glob($base.'/flashdata/plugins_data/duplex/a2/*/scene107-*'),'no retired local scene files are generated');
foreach(array('collection','linked-folder','online','future-service','similar','actor','director','writer')as$source){$c=$card;$c['_native_id']=$source;$r=DuplexMelange::card($c);port_ok($r['bg']===$render['bg'],'same renderer for '.$source);}
// PHP 5.3-compatible assertions below use variables rather than result dereferencing.
$again=$card;$again['logo']='https://image.tmdb.org/t/p/w780/DifferentTitle123.png';$again['bg']=array('https://image.tmdb.org/t/p/w1280/DifferentBackground123.jpg');$r=DuplexMelange::card($again);port_ok($r['bg']===$render['bg'],'resident Melange screen preserves ready artwork during enrichment');
$again=$card;$again['_art_index']=1;$again['bg'][]='https://image.tmdb.org/t/p/w1280/SecondBackground123.jpg';$r=DuplexMelange::card($again);port_ok($r['bg']!==$render['bg'],'explicit fanart picker index is honored');
$c=$card;$c['sources']=array('TheMovieDBTV'=>'123');$c['is_series']=true;$i=DuplexMelange::identity($c);port_ok($i['type']==='series'&&$i['id']==='tmdb:123','TMDb TV IDs remain in their namespace');
$c['sources']=array('TheMovieDB'=>'123');$i=DuplexMelange::identity($c);port_ok($i['id']==='','movie TMDb ID never enters a series request');
$meta=array('id'=>'tt7654321','imdb_id'=>'tt7654321','type'=>'movie','name'=>'Cached title','year'=>2025,'logoLang'=>'ru','logo'=>$origin.'poster-cache/logo/'.$logo,'background'=>$origin.'poster-cache/background/'.$bg);
$c=$card;$c['logo']='';$c['bg']=array();$c['sources']=array('IMDB'=>'tt7654321');$c['_native_id']='first-cold';$GLOBALS['mockMeta']=$meta;
port_ok(DuplexMelange::warm($c)&&count($GLOBALS['mockBatches'])===1,'imported HTTP/parser/cache chain runs in worker');
$r=DuplexMelange::card($c);port_ok($r['bg']===$render['bg']&&$r['logo'],'first selection reads the prepared metadata copy without opening a card');
port_ok(DuplexMelange::warm($c)&&count($GLOBALS['mockBatches'])===1,'fresh imported cache suppresses duplicate requests');
$GLOBALS['mockType']='series';$meta['type']='series';$meta['id']=$meta['imdb_id']='tt7654322';$GLOBALS['mockMeta']=$meta;$c['sources']['IMDB']='tt7654322';port_ok(!DuplexMelange::warm($c),'wrong response type is rejected');
unset($GLOBALS['mockType']);$meta['type']='movie';$meta['year']=2020;$meta['id']=$meta['imdb_id']='tt7654323';$GLOBALS['mockMeta']=$meta;$c['sources']['IMDB']='tt7654323';port_ok(DuplexMelange::warm($c),'exact typed ID is not rejected because native year differs');
$no=$card;$no['_native_id']='no-image';$no['sources']=array();$no['bg']=array();$no['logo']='';$p=DuplexMelange::header($no);port_ok(strpos(json_encode($p),json_encode($no['name']))!==false,'no-art title is readable text');
$input=array('item_id'=>'icon:0:1:native','folder_key'=>'plugin:shell_ext:movies_all');$act=DuplexMelange::info($input,$card,true);port_ok($act['data']['info']['item_id']===$input['item_id']&&$act['data']['info']['folder_key']===$input['folder_key'],'native selected item and folder scope retained');
$bareInput=array('item_id'=>'icon:timer:0:native');$bareReply=DuplexMelange::info($bareInput,$card,true);port_ok(!isset($bareReply['data']['info']['folder_key']),'timer without a native folder key must not leak the synthetic Melange folder');
$ribbonNodes=array();port_nodes($act['data']['info']['info_defs'],$ribbonNodes);$cardIds=array();$ribbonIds=array();foreach($flat as$n)if(isset($n['id']))$cardIds[]=$n['id'];foreach($ribbonNodes as$n)if(isset($n['id']))$ribbonIds[]=$n['id'];port_ok(!array_intersect($cardIds,$ribbonIds),'card and cached ribbon must have disjoint component IDs, as in upstream card/info pages');
$origin=$page['origins']['card_c1'];port_ok($origin[0]===130&&$origin[1]===288,'exact Melange layout origin, no hand-coded offset subtraction');
foreach(array('kit.php','kit_layout.php','kit_tokens.php','kit_font.php','gcomps.php','font_w.php','net.php','http_client.php')as$n){$manifest=json_decode(file_get_contents($plugin.'/lib/vendor/melange/UPSTREAM.json'),true);port_ok(hash_file('sha256',$plugin.'/lib/vendor/melange/'.$n)===$manifest['source_sha256'][$n],'verbatim upstream dependency '.$n);}
$plain=DuplexArtworkScene::plain($card);port_ok(strpos($plain,'poster-cache/background/')!==false,'lower ribbon reuses the imported background source');
$path=CbmlA2Images::dir().'/source-'.sha1($plain).'.bin';@mkdir(dirname($path),0700,true);file_put_contents($path,str_repeat('x',256));$calls=$GLOBALS['mockCalls'];
port_ok(DuplexArtworkScene::plain($card)==='file://'.$path,'prepared lower background is used directly from disk');
port_ok(DuplexArtworkScene::warmBackdrop($card)&&$GLOBALS['mockCalls']===$calls,'prepared background requires no repeated fetch');
if(!class_exists('GenreRowsScreen',false)){class GenreRowsScreen{}}require $plugin.'/lib/browse.php';$row=array('id'=>'icon:row:1:abc123');$scoped=DuplexBrowse::covers($row);$parts=explode(':',$scoped['id']);
port_ok($scoped['id']!==$row['id']&&$parts[0]==='icon'&&$parts[2]==='1'&&$parts[3]==='abc123','Melange mode invalidates old rows-info without changing Dune type, size or movie id');
port_ok(DuplexBrowse::covers($scoped)===$scoped,'mode-scoped movie ids remain stable on repeated view decoration');
$plain=array('id'=>'channel:row:1:abc123');port_ok(DuplexBrowse::covers($plain)===$plain,'non-movie tile identities are untouched');
$httpRender=null;$http=$card;$http['sources']=array('IMDB'=>'tt9876543');$http['_native_id']='http-source';$http['bg']=array(str_replace('https://','http://',$bg));
$httpRender=DuplexMelange::card($http);port_ok($httpRender['bg']===$render['bg'],'native HTTP TMDb artwork uses exactly the same Melange composition as HTTPS');
foreach(array('view_catalog_info.php','cp_meta.php') as $n)port_ok(hash_file('sha256',$plugin.'/lib/vendor/melange/'.$n)===$manifest['source_sha256'][$n],'complete original module '.$n);
$catalog=file_get_contents($plugin.'/lib/vendor/melange/view_catalog.php');port_ok(hash('sha256',str_replace(array("\r\n",'plugin_file://%duplex%/melange/'),array("\n",'plugin_file://img/'),$catalog))===$manifest['normalized_source_sha256']['view_catalog.php'],'complete original catalog view with resource namespace adaptation only');
$full=file_get_contents($plugin.'/lib/vendor/melange/view_catalog_info.php');port_ok(strpos($full,'function mel_catv_info(')!==false,'full original selection handler is installed');
$adapter=file_get_contents($plugin.'/lib/melange.php');port_ok(strpos($adapter,'mel_catv_info($in)')!==false&&strpos($adapter,'mel_cpm_fill(')!==false,'host calls original selection and metadata handlers');
$batchCards=array();for($j=0;$j<7;$j++){$v=$card;$v['sources']=array('IMDB'=>'tt876540'.$j);$batchCards[]=$v;}
$GLOBALS['mockMeta']=$meta;$GLOBALS['mockMeta']['year']=2025;DuplexMelange::warmMany($batchCards);
port_ok(count($GLOBALS['mockBatches'])>=2,'native neighbors use original Melange batch metadata transport');foreach($GLOBALS['mockBatches']as$b)port_ok(count($b)<=MEL_HTTP_PAR,'original bounded batch size');
foreach($batchCards as$v){$b=DuplexMelange::tile($v);port_ok($b['logo']!==''&&$b['background']!=='','batch publishes complete tile before focus');}
$count=count($GLOBALS['mockBatches']);DuplexMelange::warmMany($batchCards);port_ok(count($GLOBALS['mockBatches'])===$count,'ready neighbor cache does not repeat batches');
$legacy=DuplexBrowse::covers(array('id'=>'icon:mel20-c-row:1:abc123'));port_ok($legacy['id']==='icon:'.DuplexBrowse::INFO_CACHE_VERSION.'-c-row:1:abc123','old subset reply cache is migrated without nesting row identifiers');
$host=str_replace("\r\n","\n",file_get_contents($plugin.'/lib/vendor/melange/host_bindings.php'));$start=strpos($host,'function mel_srch_rows_clear(');$stop=strpos($host,"\n}\n",$start)+3;port_ok(hash('sha256',substr($host,$start,$stop-$start))===$manifest['extracted_function_sha256']['mel_srch_rows_clear'],'verbatim source cache-clear/requery function is imported');
port_ok(hash_file('sha256',$plugin.'/lib/vendor/melange/cache_support.php')===$manifest['cache_support_sha256'],'imported cache support functions match recorded source transfer');
$completeCalls=$GLOBALS['mockCalls'];$completeBatches=count($GLOBALS['mockBatches']);DuplexMelange::warmMany(array($card));
port_ok($GLOBALS['mockCalls']===$completeCalls&&count($GLOBALS['mockBatches'])===$completeBatches,'complete native graphics never trigger a redundant metadata request');
$stableSeed=array('name'=>$card['name'],'year'=>2025,'tab'=>'movies');$stableId=DuplexNative::remember(str_repeat('7',24),DuplexNative::movieURL(str_repeat('7',24)),$stableSeed,array());$stableSeed['id']=$stableId;
$stablePath=DuplexNative::data().'/a2/'.DuplexNative::SCOPE.'/'.$stableId.'.json';CbmlStore::write($stablePath,$card);
DuplexArtwork::warm($base,DuplexNative::data(),DuplexNative::SCOPE,$stableSeed,array());$firstWarm=CbmlStore::read($stablePath);usleep(1100000);DuplexArtwork::warm($base,DuplexNative::data(),DuplexNative::SCOPE,$stableSeed,array());$secondWarm=CbmlStore::read($stablePath);
port_ok($firstWarm['_revision']===$secondWarm['_revision'],'warming identical artwork in another second does not create a new render revision');
$overviewCard=$card;$overviewCard['sources']=array('IMDB'=>'tt88990011');$overviewCard['desc']='x';
$overviewTile=DuplexMelange::seed($card);$overviewTile['id']=$overviewTile['imdb_id']='tt88990011';$overviewTile['description']='Cached complete synopsis';
mel_cat_cache_write('tile:movie:tt88990011',1,array($overviewTile));$beforeOverviewCalls=$GLOBALS['mockCalls'];$resolvedOverview=DuplexMelange::tile($overviewCard);
port_ok($resolvedOverview['description']==='Cached complete synopsis','placeholder native seed cannot shadow a prepared Melange overview');
port_ok($GLOBALS['mockCalls']===$beforeOverviewCalls,'overview fallback reads the existing cache without a network request');
require $plugin.'/lib/patcher.php';DuplexPatcher::purgeTree($base,$base);echo "Melange port: $checks focused checks passed\n";
