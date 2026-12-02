<?php
session_start();
include("connectDatabase.php");
header('Content-Type: application/json');
function deleteRespond($data,$code=200) { http_response_code($code); echo json_encode($data); exit; }
$role = $_SESSION['role'] ?? '';
$userId = (int)($_SESSION['userId'] ?? 0);
if ($userId<=0 || !in_array($role,['admin','agent'],true)) deleteRespond(["success"=>false,"error"=>"Unauthorized"],401);
$tab = $_POST['tab'] ?? '';
$id = (int)($_POST['id'] ?? 0);
if ($id<=0) deleteRespond(["success"=>false,"error"=>"Invalid ID"]);

if ($tab==='properties') {
    // Soft delete + audit trail, matching delete.php. Agents may only delete
    // their own listings; admins may delete any listing.
    if ($role==='agent') {
        $own=$conn->prepare("SELECT agentID FROM property_listings WHERE id=? LIMIT 1");
        $own->bind_param('i',$id); $own->execute(); $row=$own->get_result()->fetch_assoc();
        if (!$row) deleteRespond(["success"=>false,"error"=>"Property not found"]);
        if ((int)$row['agentID']!==$userId) deleteRespond(["success"=>false,"error"=>"Not your listing"],403);
    }
    $rowStmt=$conn->prepare("SELECT * FROM property_listings WHERE id=? LIMIT 1");
    $rowStmt->bind_param('i',$id); $rowStmt->execute(); $row=$rowStmt->get_result()->fetch_assoc();
    if (!$row) deleteRespond(["success"=>false,"error"=>"Property not found"]);
    $snapshot=json_encode($row);
    $actorEmail=trim($_SESSION['email']??'');
    $conn->begin_transaction();
    $del=$conn->prepare("UPDATE property_listings SET deleted_at=NOW(), deleted_by=? WHERE id=?");
    $del->bind_param('ii',$userId,$id); $ok1=$del->execute();
    $audit=$conn->prepare("INSERT INTO property_audit (propertyID,action,fieldChanged,oldValue,newValue,changedBy) VALUES (?,'Deleted',NULL,?,NULL,?)");
    $audit->bind_param('iss',$id,$snapshot,$actorEmail); $ok2=$audit->execute();
    if ($ok1 && $ok2) { $conn->commit(); deleteRespond(["success"=>true]); }
    $conn->rollback(); deleteRespond(["success"=>false,"error"=>"Could not delete property."],500);
}

$tables=['showings'=>'sched_viewings','offers'=>'offers','leads'=>'lead_buyers'];
if (!isset($tables[$tab])) deleteRespond(["success"=>false,"error"=>"Unknown tab"]);
if ($role!=='admin') {
    // Agents may delete only their own scheduled viewings.
    if ($tab!=='showings') deleteRespond(["success"=>false,"error"=>"Only administrators can delete this record."],403);
    $own=$conn->prepare("SELECT id FROM sched_viewings WHERE id=? AND agentID=? LIMIT 1");
    $own->bind_param('ii',$id,$userId); $own->execute();
    if (!$own->get_result()->num_rows) deleteRespond(["success"=>false,"error"=>"Viewing not found or not assigned to you."],403);
}
$table=$tables[$tab];
$stmt=$conn->prepare("DELETE FROM `$table` WHERE id=?");
$stmt->bind_param('i',$id);
if ($stmt->execute()) deleteRespond(["success"=>true]);
deleteRespond(["success"=>false,"error"=>"Could not delete record."],500);
