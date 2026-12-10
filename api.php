<?php
if(empty($_GET['api'])) {
  http_response_code(400);
  exit();
}
$scon = new mysqli('localhost', 'telloruser', 'tellorpasswd', 'tellordb');
$scon->set_charset('utf8mb4');
mysqli_report(MYSQLI_REPORT_OFF);
header("content-type: application/json");
header("cache-control: no-store");

switch ($_GET['api']) {
  case 'getBoards': getBoards(); break;
  case 'getBoard': getBoard(); break;
  case 'newBoard': newBoard(); break;
  case 'editBoard': editBoard(); break;
  case 'addList': addList(); break;
  case 'renameList': renameList(); break;
  case 'moveList': moveList(); break;
  case 'newCard': newCard(); break;
  case 'addTag': addTag(); break;
  case 'getCard': getCard(); break;
  case 'saveCard': saveCard(); break;
  case 'moveCard': moveCard(); break;
  case 'deleteList': deleteList(); break;
  case 'delTag': delTag(); break;
  case 'cardColor': cardColor(); break;
  case 'archiveCard': archiveCard(); break;
  case 'deleteBoard': deleteBoard(); break;
  case 'export': export(); break;
  case 'import': import(); break;
  default: http_response_code(400);
}
$scon->close();


function getBoards() { //Get Boards
  global $scon;
  $res = $scon->query('SELECT * FROM boards');
  if(!empty($res) && mysqli_num_rows($res) > 0) {
    $rows = mysqli_fetch_all($res, MYSQLI_ASSOC);
    echo json_encode($rows);
  }
  else echo '[]';
}


function getCard() { //Get Card
  global $scon;
  $res = $scon->query('SELECT date_format(cdate,"%e %b %Y") AS cdate,date_format(mdate,"%e %b %Y") AS mdate,description FROM cards WHERE board="'.$_GET['bid'].'" AND list="'.$_GET['listid'].'" AND id="'.$_GET['cardid'].'" LIMIT 1');
  if(!empty($res) && mysqli_num_rows($res) === 1) {
    $row = mysqli_fetch_assoc($res);
    echo json_encode($row);
  }
  else http_response_code(404);
}


function getBoard() { //Get Board (lists + cards)
  global $scon;
  $res = $scon->query('SELECT 1 FROM boards WHERE id="'.$_GET['bid'].'"');
  if(!$res || !mysqli_num_rows($res)) {
    http_response_code(404);
    return;
  }
  $resL = $scon->query('SELECT id,ordr,name,0 as "start",0 as "end" FROM lists WHERE board="'.$_GET['bid'].'" ORDER BY ordr asc');
  $resC = $scon->query('SELECT list,id,parent,title,tags,color,IF(description IS NULL,null,1) AS description FROM cards WHERE board="'.$_GET['bid'].'"');
  $rowsL = mysqli_fetch_all($resL, MYSQLI_ASSOC);
  $rowsC = mysqli_fetch_all($resC, MYSQLI_ASSOC);
  $res = new stdClass();
  $res->lists = $rowsL;
  $res->cards = $rowsC;
  echo json_encode($res);
}


function newBoard() { //New Board
  global $scon;
  $bid = idGen32();
  $bgimg = $_GET['imgurl'] ?: null;

  $sq = $scon->prepare('INSERT INTO boards(id,name,bgimg) VALUES(?,?,?)');
  $sq->bind_param('sss', $bid, $_GET['name'], $bgimg);
  $err = $sq->execute();
  $sq->close();

  if($err) echo $bid;
  else http_response_code(500);
}


function editBoard() { //Edit Board
  global $scon;
  $sq = $scon->prepare('UPDATE boards SET name=?,bgimg=? WHERE id=?');
  $sq->bind_param('sss', $_GET['name'], $_GET['imgurl'], $_GET['bid']);
  $err = $sq->execute();
  $sq->close();

  if(!$err) http_response_code(500);
}


function addList() { //Add List
  global $scon;
  $lid = idGen32();
  //idempotency check
  $res = $scon->query('SELECT 1 FROM lists WHERE board="'.$_GET['bid'].'" AND ordr >= '.$_GET['pos'].' LIMIT 1');
  if(mysqli_num_rows($res) !== 0) {http_response_code(409); return;}

  $sq = $scon->prepare('INSERT INTO lists(board,id,ordr,name) VALUES(?,?,?,?)');
  $sq->bind_param('ssss', $_GET['bid'], $lid, $_GET['pos'], $_GET['name']);
  $err = $sq->execute();
  $sq->close();

  if($err) echo $lid;
  else http_response_code(500);
}


function renameList() { //Rename List
  global $scon;
  $sq = $scon->prepare('UPDATE lists SET name=? WHERE board=? AND id=? LIMIT 1');
  $sq->bind_param('sss', $_GET['title'], $_GET['bid'], $_GET['listid']);
  $err = $sq->execute();
  $sq->close();

  if(!$err) http_response_code(500);
}


function moveList() { //Move List
  global $scon;
  //idempotency check
  $res = $scon->query('SELECT 1 FROM lists WHERE board="'.$_GET['bid'].'" AND id="'.$_GET['lid1'].'" AND ordr='.$_GET['ordr1'].' LIMIT 1');
  if(mysqli_num_rows($res) !== 1) {http_response_code(409); return;}
  $res = $scon->query('SELECT 1 FROM lists WHERE board="'.$_GET['bid'].'" AND id="'.$_GET['lid2'].'" AND ordr='.$_GET['ordr2'].' LIMIT 1');
  if(mysqli_num_rows($res) !== 1) {http_response_code(409); return;}

  $res = $scon->query('UPDATE lists SET ordr="'.$_GET['ordr2'].'" WHERE board="'.$_GET['bid'].'" AND id="'.$_GET['lid1'].'" LIMIT 1');
  $res = $scon->query('UPDATE lists SET ordr="'.$_GET['ordr1'].'" WHERE board="'.$_GET['bid'].'" AND id="'.$_GET['lid2'].'" LIMIT 1');
  if(!$res)
    http_response_code(500);
}


function newCard() { //Add Card
  global $scon;
  $cardid = idGen32();
  //idempotency check
  if($_GET['pid'] === '0') { //only card in list
    $res = $scon->query('SELECT 1 FROM lists WHERE board="'.$_GET['bid'].'" AND id="'.$_GET['listid'].'" LIMIT 1');
    if(mysqli_num_rows($res) !== 1) {http_response_code(409); return;}
    $res = $scon->query('SELECT 1 FROM cards WHERE board="'.$_GET['bid'].'" AND list="'.$_GET['listid'].'" LIMIT 1');
    if(mysqli_num_rows($res) !== 0) {http_response_code(409); return;}
  }
  else { 
    $res = $scon->query('SELECT 1 FROM cards WHERE board="'.$_GET['bid'].'" AND list="'.$_GET['listid'].'" AND id="'.$_GET['pid'].'" LIMIT 1');
    if(mysqli_num_rows($res) !== 1) {http_response_code(409); return;}
    $res = $scon->query('SELECT 1 FROM cards WHERE board="'.$_GET['bid'].'" AND list="'.$_GET['listid'].'" AND parent="'.$_GET['pid'].'" LIMIT 1');
    if(mysqli_num_rows($res) !== 0) {http_response_code(409); return;}
  }

  $sq = $scon->prepare('INSERT INTO cards(board,list,id,parent,title,tags,description) VALUES(?,?,?,?,?,null,null)');
  $sq->bind_param('sssss', $_GET['bid'], $_GET['listid'], $cardid, $_GET['pid'], $_GET['title']);
  $err = $sq->execute();
  $sq->close();

  if($err) echo $cardid;
  else http_response_code(500);
}


function addTag() { //Add Tag
  global $scon;
  $color = $_GET['color'];
  if(preg_match("/^[a-zA-Z0-9#]{3,7}$/", $color)) {
    $res = $scon->query('UPDATE cards SET tags=CONCAT_WS(" ", tags, "'.$color.'") WHERE board="'.$_GET['bid'].'" AND list="'.$_GET['listid'].'" AND id="'.$_GET['cardid'].'" LIMIT 1');
    if(!$res) http_response_code(500);
  }
  else http_response_code(400);
}


function saveCard() { //Save Card
  global $scon;
  if($_SERVER['REQUEST_METHOD'] !== 'POST') {http_response_code(400); return;}
  $desc = file_get_contents('php://input') ?: null;
  $sq = $scon->prepare('UPDATE cards SET title=?,description=? WHERE board=? AND list=? AND id=? LIMIT 1');
  $sq->bind_param('sssss', $_GET['title'], $desc, $_GET['bid'], $_GET['listid'], $_GET['cardid']);
  $err = $sq->execute();
  $sq->close();

  if(!$err) http_response_code(500);
}


function moveCard() { //Move Card
  global $scon;
  if($_GET['stid'] === $_GET['dpid'] || $_GET['stid'] === $_GET['dtid']) {
    http_response_code(400);
    return;
  }
  //idempotency check
  //source
  $res = $scon->query('SELECT parent FROM cards WHERE board="'.$_GET['bid'].'" AND list="'.$_GET['slid'].'" AND id="'.$_GET['stid'].'" LIMIT 1');
  if(mysqli_num_rows($res) !== 1) {http_response_code(409); return;}
  $parent = mysqli_fetch_array($res)[0];
  if($parent !== $_GET['spid']) {http_response_code(409); return;}
  //void
  if($_GET['vtid'] !== '0') { //src not last in list
    $res = $scon->query('SELECT parent FROM cards WHERE board="'.$_GET['bid'].'" AND list="'.$_GET['slid'].'" AND id="'.$_GET['vtid'].'" LIMIT 1');
    if(mysqli_num_rows($res) !== 1) {http_response_code(409); return;}
    $parent = mysqli_fetch_array($res)[0];
    if($parent !== $_GET['stid']) {http_response_code(409); return;}
  }
  else { //src is last in list
    $res = $scon->query('SELECT 1 FROM cards WHERE board="'.$_GET['bid'].'" AND parent="'.$_GET['stid'].'" LIMIT 1');
    if(mysqli_num_rows($res) !== 0) {http_response_code(409); return;}
  }
  //dest
  if($_GET['dtid'] === '0') { //dest last in list
    if($_GET['dpid'] !== '0') {
      $res = $scon->query('SELECT 1 FROM cards WHERE board="'.$_GET['bid'].'" AND list="'.$_GET['dlid'].'" AND id="'.$_GET['dpid'].'" LIMIT 1');
      if(mysqli_num_rows($res) !== 1) {http_response_code(409); return;}
      $res = $scon->query('SELECT 1 FROM cards WHERE board="'.$_GET['bid'].'" AND list="'.$_GET['dlid'].'" AND parent="'.$_GET['dpid'].'" LIMIT 1');
      if(mysqli_num_rows($res) !== 0) {http_response_code(409); return;}
    }
    else { //dest only in list
      $res = $scon->query('SELECT 1 FROM lists WHERE board="'.$_GET['bid'].'" AND id="'.$_GET['dlid'].'" LIMIT 1');
      if(mysqli_num_rows($res) !== 1) {http_response_code(409); return;}
    }
  }
  else { //dest not last in list
    $res = $scon->query('SELECT parent FROM cards WHERE board="'.$_GET['bid'].'" AND list="'.$_GET['dlid'].'" AND id="'.$_GET['dtid'].'" LIMIT 1');
    if(mysqli_num_rows($res) !== 1) {http_response_code(409); return;}
    $parent = mysqli_fetch_array($res)[0];
    if($parent !== $_GET['dpid']) {http_response_code(409); return;}
  }

  //set src pid to dest pid
  $scon->query('UPDATE cards SET parent="'.$_GET['dpid'].'",list="'.$_GET['dlid'].'" WHERE board="'.$_GET['bid'].'" AND id="'.$_GET['stid'].'" LIMIT 1');
  //set dest pid to src id
  if($_GET['dtid'] !== '0')
    $scon->query('UPDATE cards SET parent="'.$_GET['stid'].'" WHERE board="'.$_GET['bid'].'" AND id="'.$_GET['dtid'].'" LIMIT 1');
  //set void pid to src pid
  if($_GET['vtid'] !== '0')
    $scon->query('UPDATE cards SET parent="'.$_GET['spid'].'" WHERE board="'.$_GET['bid'].'" AND id="'.$_GET['vtid'].'" LIMIT 1');
}


function deleteList() { //Delete List
  global $scon;
  if($_SERVER['REQUEST_METHOD'] !== 'PUT') {http_response_code(400); return;}
  $res = $scon->query('INSERT INTO archive SELECT * FROM cards WHERE board="'.$_GET['bid'].'" AND list="'.$_GET['listid'].'"');
  $res = $scon->query('DELETE FROM cards WHERE board="'.$_GET['bid'].'" AND list="'.$_GET['listid'].'"');
  $res = $scon->query('DELETE FROM lists WHERE board="'.$_GET['bid'].'" AND id="'.$_GET['listid'].'"');
  if(!$res) http_response_code(500);
}


function delTag() { //Delete Tag
  global $scon;
  $color = $_GET['color'];
  $res = $scon->query('SELECT tags FROM cards WHERE board="'.$_GET['bid'].'" AND list="'.$_GET['listid'].'" AND id="'.$_GET['cardid'].'" LIMIT 1');
  if(empty($res) || mysqli_num_rows($res) !== 1) {
    http_response_code(404);
    return;
  }
  $tag = mysqli_fetch_array($res)[0];
  $tag = preg_replace("/\B$color\b\s?/", '', $tag);
  $tag = trim($tag);
  $tag = empty($tag) ? 'null' : '"'.$tag.'"';

  $res = $scon->query('UPDATE cards SET tags='.$tag.' WHERE board="'.$_GET['bid'].'" AND list="'.$_GET['listid'].'" AND id="'.$_GET['cardid'].'" LIMIT 1');
  if(!$res) http_response_code(500);
}


function cardColor() { //Card Color
  global $scon;
  $color = (empty($_GET['color']) || $_GET['color'] === '#f0f0f0') ? 'null' : '"'.$_GET['color'].'"';
  $res = $scon->query('UPDATE cards SET color='.$color.' WHERE board="'.$_GET['bid'].'" AND list="'.$_GET['listid'].'" AND id="'.$_GET['cardid'].'" LIMIT 1');
  if(!$res) http_response_code(500);
}


function archiveCard() { //Archive Card
  global $scon;

  //idempotency check
  $res = $scon->query('SELECT parent FROM cards WHERE board="'.$_GET['bid'].'" AND list="'.$_GET['listid'].'" AND id="'.$_GET['cardid'].'" LIMIT 1');
  if(mysqli_num_rows($res) !== 1) {http_response_code(409); return;}
  $parent = mysqli_fetch_array($res)[0];
  if($parent !== $_GET['pid']) {http_response_code(409); return;}

  $res = $scon->query('INSERT INTO archive SELECT * FROM cards WHERE board="'.$_GET['bid'].'" AND list="'.$_GET['listid'].'" AND id="'.$_GET['cardid'].'" LIMIT 1');
  $res = $scon->query('UPDATE cards SET parent="'.$_GET['pid'].'" WHERE board="'.$_GET['bid'].'" AND list="'.$_GET['listid'].'" AND parent="'.$_GET['cardid'].'" LIMIT 1');
  $res = $scon->query('DELETE FROM cards WHERE board="'.$_GET['bid'].'" AND list="'.$_GET['listid'].'" AND id="'.$_GET['cardid'].'" LIMIT 1');
  if(!$res)
    http_response_code(500);
}


function deleteBoard() { //Delete Board
  global $scon;
  if($_SERVER['REQUEST_METHOD'] !== 'PUT') {http_response_code(400); return;}
  $scon->query('INSERT INTO archive SELECT * FROM cards WHERE board="'.$_GET['bid'].'"');
  $scon->query('DELETE FROM cards WHERE board="'.$_GET['bid'].'"');
  $scon->query('DELETE FROM lists WHERE board="'.$_GET['bid'].'"');
  $res = $scon->query('DELETE FROM boards WHERE id="'.$_GET['bid'].'"');
  if(!$res) http_response_code(404);
}


function export() { //Export Board
  global $scon;
  $res = $scon->query('SELECT * FROM boards WHERE id="'.$_GET['bid'].'"');
  if(empty($res) || mysqli_num_rows($res) !== 1) {
    http_response_code(404);
    return;
  }
  $data = (object)mysqli_fetch_assoc($res);
  $resL = $scon->query('SELECT id,ordr,name FROM lists WHERE board="'.$_GET['bid'].'" ORDER BY ordr asc');
  $resC = $scon->query('SELECT list,id,parent,title,tags,color,cdate,mdate,description FROM cards WHERE board="'.$_GET['bid'].'"');
  $rowsL = mysqli_fetch_all($resL, MYSQLI_ASSOC);
  $rowsC = mysqli_fetch_all($resC, MYSQLI_ASSOC);
  $data->lists = $rowsL;
  $data->cards = $rowsC;

  header('content-disposition: attachment; filename="tellor_'.$data->id.'.json"');
  echo json_encode($data);
}


function import() { //Import Board
  if($_SERVER['REQUEST_METHOD'] !== 'POST') {http_response_code(400); return;}
  $dataRaw = file_get_contents('php://input');
  $data = json_decode($dataRaw);
  if(!$data) {
    http_response_code(400);
    return;
  }
  if(isset($data->nodeId)) importTrello($data);
  else if(isset($data->name)) importTellor($data);
  else http_response_code(400);
}


function cleanup($boardID) {
  global $scon;
  $scon->query('DELETE FROM cards WHERE board="'.$boardID.'"');
  $scon->query('DELETE FROM lists WHERE board="'.$boardID.'"');
  $scon->query('DELETE FROM boards WHERE id="'.$boardID.'"');
  http_response_code(500);
}


function importTellor($data) { //Import Tellor
  global $scon;
  $bid = $data->id;
  $sq = $scon->prepare('INSERT INTO boards(id,name,bgimg) VALUES(?,?,?)');
  $sq->bind_param('sss', $bid, $data->name, $data->bgimg);
  $err = $sq->execute();
  if(!$err) {
    $bid = idGen32();
    $err = $sq->execute();
    if(!$err) {http_response_code(500); return;}
  }

  $sq = $scon->prepare('INSERT INTO lists(board,id,ordr,name) VALUES(?,?,?,?)');
  foreach($data->lists as $list) {
    $sq->bind_param('ssis', $bid, $list->id, $list->ordr, $list->name);
    $err = $sq->execute();
    if(!$err) { //abort and rollback
      cleanup($bid);
      return;
    }
  }
  $sq->close();
  $sq = $scon->prepare('INSERT INTO cards VALUES(?,?,?,?,?,?,?,?,?,?)');
  foreach($data->cards as $card) {
    $sq->bind_param('ssssssssss', $bid, $card->list, $card->id, $card->parent, $card->title, $card->tags, $card->color, $card->cdate, $card->mdate, $card->description);
    $err = $sq->execute();
    if(!$err) { //abort and rollback
      cleanup($bid);
      return;
    }
  }
  $sq->close();
  echo $bid;
}


function importTrello($data) { //Import Trello
  global $scon;
  $colorCodes = array("black" => "#000", "silver" => "#BBB", "gray" => "#888", "white" => "#FFF", "maroon" => "800", "red" => "#F00", "orange" => "#F80", "pink" => "#F8F", "purple" => "#808", "fuchsia" => "#F0F", "green" => "#080", "lime" => "#0F0", "olive" => "#880", "yellow" => "#FF0", "navy" => "#008", "blue" => "#00F", "teal" => "#088", "aqua" => "#0FF", "sky" => "#88F");

  $bid = idGen32();
  $boardName = str_replace(["\r","\n"], '', trim($data->name));
  $sq = $scon->prepare('INSERT INTO boards(id,name,bgimg) VALUES(?,?,?)');
  $sq->bind_param('sss', $bid, $boardName, $data->prefs->backgroundImage);
  $err = $sq->execute();
  if(!$err) {http_response_code(500); return;}

  usort($data->cards, function($a, $b) {return $a->pos <=> $b->pos;});

  $sqlCards = $scon->prepare('INSERT INTO cards VALUES(?,?,?,?,?,?,null,default,?,?)');
  $sqlLists = $scon->prepare('INSERT INTO lists(board,id,ordr,name) VALUES(?,?,?,?)');

  foreach($data->lists as $list) {
    if($list->closed) continue;
    $lid = idGen32();
    $sqlLists->bind_param('ssis', $bid, $lid, $list->pos, $list->name);
    $err = $sqlLists->execute();
    if(!$err) { //abort and rollback
      cleanup($bid);
      return;
    }

    $pid = "0";
    foreach($data->cards as $card) {
      if($card->closed || $card->idList	!== $list->id) continue;
      $cid = idGen32();

      $tags = "";
      foreach($card->labels as $label) { //tags
        if(empty($label->color)) continue;
        if(strpos($label->color, '#') === 0)
          $tag = substr($label->color, 1);
        else
          $tag = $colorCodes[$label->color];
        if($tag)
          $tags .= $tag . ' ';
      }
      $tags = trim($tags);
      $dateLastActivity = date('Y-m-d H:i:s', strtotime($card->dateLastActivity));

      $sqlCards->bind_param('ssssssss', $bid, $lid, $cid, $pid, $card->name, $tags, $dateLastActivity, $card->desc);
      $err = $sqlCards->execute();
      if(!$err) { //abort and rollback
        cleanup($bid);
        return;
      }
      $pid = $cid;
    }
  }

  $sqlLists->close();
  $sqlCards->close();
  echo $bid;
}


function idGen32() {
  $chars = '';
  $bytes = random_bytes(16);

  for($i = 0; $i < 16; $i++) {
    $byte = ord($bytes[$i]) & 31;
    $byte += ($byte > 9) ? 87 : 48;
    $chars .= chr($byte);
  }
  return $chars;
}

?>
