<?php
session_start();
include("connectDatabase.php");
header('Content-Type: application/json');
function statusRespond($data, $code=200) { http_response_code($code); echo json_encode($data); exit; }
$role = $_SESSION['role'] ?? '';
$userId = (int)($_SESSION['userId'] ?? 0);
if ($userId <= 0 || !in_array($role, ['admin','agent'], true)) statusRespond(["success"=>false,"error"=>"Unauthorized"],401);
$tab = $_POST['tab'] ?? '';
$id = (int)($_POST['id'] ?? 0);
$status = trim($_POST['status'] ?? '');
$tables = ['properties'=>'property_listings','leads'=>'lead_buyers','offers'=>'offers','agents'=>'agents','showings'=>'sched_viewings'];
if (!isset($tables[$tab]) || $id<=0 || $status==='') statusRespond(["success"=>false,"error"=>"Invalid tab, ID, or status."]);

// Only admins may change administrative/business statuses. Agents may update
// viewing status for viewings assigned to them.
if ($role === 'agent') {
    if ($tab !== 'showings') statusRespond(["success"=>false,"error"=>"Only administrators can change this status."],403);
    $own = $conn->prepare("SELECT id FROM sched_viewings WHERE id=? AND agentID=? LIMIT 1");
    $own->bind_param('ii',$id,$userId); $own->execute();
    if (!$own->get_result()->num_rows) statusRespond(["success"=>false,"error"=>"Viewing not found or not assigned to you."],403);
    if (!in_array($status,['Scheduled','Confirmed','Completed','Cancelled','Pending'],true)) statusRespond(["success"=>false,"error"=>"Invalid viewing status."]);
}
if ($tab==='agents' && !in_array($status,['pending','active','disabled'],true)) statusRespond(["success"=>false,"error"=>"Invalid agent status."]);
if ($tab==='properties' && !in_array($status,['Available','Sold','Pending','Reserved'],true)) statusRespond(["success"=>false,"error"=>"Invalid property status."]);
$idColumn = ($tab==='agents') ? 'agentID' : 'id';
$table = $tables[$tab];
$stmt = $conn->prepare("UPDATE `$table` SET status=? WHERE `$idColumn`=?");
if (!$stmt) statusRespond(["success"=>false,"error"=>"Database prepare failed."],500);
$stmt->bind_param('si',$status,$id);
if (!$stmt->execute()) statusRespond(["success"=>false,"error"=>"Could not update status."],500);
statusRespond(["success"=>true,"affected"=>$stmt->affected_rows]);
