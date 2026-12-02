<?php
    // Buffer all output so any stray warning/notice text (or leading
    // whitespace from an included file) never gets mixed into the JSON
    // response — this is what was causing "Unexpected token '<'" errors.
    ob_start();

    error_reporting(E_ALL);
    // Log errors instead of displaying them inline as HTML, which is what
    // originally broke JSON parsing on the frontend.
    ini_set('display_errors', 0);
    ini_set('log_errors', 1);

    header('Content-Type: application/json');

    include("connectDatabase.php");

    $tab    = $_GET['tab'] ?? '';
    $page   = isset($_GET['page']) ? (int)$_GET['page'] : 1;
    // FIX: previously hardcoded to 10, ignoring the ?limit= sent by the frontend
    // (agenting.js requests limit=9999 to fetch everything in one call).
    $limit  = isset($_GET['limit']) ? (int)$_GET['limit'] : 10;
    $offset = ($page - 1) * $limit;
    $search = mysqli_real_escape_string($conn, $_GET['search'] ?? '');

    $data  = [];
    $total = 0;

    function fail($msg) {
        ob_clean();
        echo json_encode([
            "success" => false,
            "error" => $msg
        ]);
        exit;
    }

    // FIX: getSessionAgentId() replaces the old `intval($_SESSION['userId'] ?? 0)`.
    // agentView.php only ever sets $_SESSION['email'], $_SESSION['role'],
    // $_SESSION['firstName'], and $_SESSION['lastName'] — there is no
    // $_SESSION['userId'] set anywhere, so the old code always fell back to 0
    // and every agent-scoped query silently matched zero rows.
    // This checks the common key names your login script might actually use.
    // TODO: once you confirm the real key in loginHandler.php, replace the
    // body of this function with a single line, e.g.:
    //     return intval($_SESSION['agentID'] ?? 0);
    function getSessionAgentId() {
        return intval(
            $_SESSION['agentID']
            ?? $_SESSION['userId']
            ?? $_SESSION['id']
            ?? 0
        );
    }

    if ($tab === "properties") {
        session_start();

        $currentRole = $_SESSION['role'] ?? '';
        $currentUid  = getSessionAgentId();
        $trashMode   = ($_GET['view'] ?? '') === 'trash';
        
        // Sanitize inputs
        $searchEscaped = mysqli_real_escape_string($conn, $search);
        $min = floatval($_GET['minPrice'] ?? 0);
        $max = floatval($_GET['maxPrice'] ?? 9999999999);
        
        // Define conditions
        $deletedCond = $trashMode ? "deleted_at IS NOT NULL" : "deleted_at IS NULL";
        $searchCond  = ($search !== "") 
            ? "AND (address LIKE '%$searchEscaped%' OR location LIKE '%$searchEscaped%')" 
            : "";
        $priceCond   = "AND price BETWEEN $min AND $max";

        // Build the base WHERE clause for both Count and Data queries
        $whereClause = ($currentRole === "agent") 
            ? "WHERE agentID = $currentUid AND $deletedCond $searchCond $priceCond"
            : "WHERE $deletedCond $searchCond $priceCond";

        // 1. Get accurate filtered count
        $countRes = mysqli_query($conn, "SELECT COUNT(*) AS c FROM property_listings $whereClause");
        $total = mysqli_fetch_assoc($countRes)['c'];
        
        // 2. Get paginated data
        $query = ($currentRole === "agent")
            ? mysqli_query($conn, "
                SELECT * 
                FROM property_listings 
                $whereClause 
                ORDER BY price ASC 
                LIMIT $limit OFFSET $offset")
            : mysqli_query($conn, "
                SELECT pl.*, CONCAT(a.firstName,' ',a.lastName) AS agentName
                FROM property_listings pl
                LEFT JOIN agents a ON pl.agentID = a.agentID
                $whereClause
                ORDER BY price ASC 
                LIMIT $limit OFFSET $offset");
        
        if (!$query) {
            fail(mysqli_error($conn));
        }
        
        while ($row = mysqli_fetch_assoc($query)) {
            $data[] = $row;
        }
    }

    elseif ($tab === "showings") {
    session_start();

    $currentRole = $_SESSION['role'] ?? '';
    $agentID     = getSessionAgentId();
    $searchEscaped = mysqli_real_escape_string($conn, $search);

    // 1. Determine base condition based on role
    // Admins see everything (1=1), agents see only their own
    $roleCond = ($currentRole === 'admin') ? "1=1" : "sv.agentID = $agentID";

    // 2. Build search condition
    // Search by property address or lead name
    $searchCond = ($search !== "") 
        ? "AND (pl.address LIKE '%$searchEscaped%' OR lb.firstName LIKE '%$searchEscaped%' OR lb.lastName LIKE '%$searchEscaped%')" 
        : "";

    // 3. Count query (must include joins to allow filtering on joined columns)
    $countRes = mysqli_query($conn, "
        SELECT COUNT(*) AS c 
        FROM sched_viewings sv
        LEFT JOIN property_listings pl ON sv.propertyID = pl.id
        LEFT JOIN lead_buyers lb ON sv.leadID = lb.id
        WHERE $roleCond $searchCond
    ");
    $total = mysqli_fetch_assoc($countRes)['c'];

    // 4. Data query
    $query = mysqli_query($conn, "
        SELECT sv.id, sv.datetime, sv.status,
               pl.address AS property,
               CONCAT(lb.firstName, ' ', lb.lastName) AS lead
        FROM sched_viewings sv
        LEFT JOIN property_listings pl ON sv.propertyID = pl.id
        LEFT JOIN lead_buyers lb ON sv.leadID = lb.id
        WHERE $roleCond $searchCond
        ORDER BY sv.datetime ASC
        LIMIT $limit OFFSET $offset
    ");

    if (!$query) {
        fail(mysqli_error($conn));
    }

    while ($row = mysqli_fetch_assoc($query)) {
        $data[] = $row;
    }
}

elseif ($tab === "leads") {
        session_start();
        $searchEscaped = mysqli_real_escape_string($conn, $search);

        // lead_buyers has no agent-assignment column, so every agent
        // (and admin) sees the same full list of leads.
        $roleCond = "1=1";
        $searchCond = ($search !== "") ? "AND (firstName LIKE '%$searchEscaped%' OR lastName LIKE '%$searchEscaped%' OR neighborhood LIKE '%$searchEscaped%')" : "";

        $countRes = mysqli_query($conn, "SELECT COUNT(*) AS c FROM lead_buyers WHERE $roleCond $searchCond");
        if (!$countRes) fail(mysqli_error($conn));
        $total = mysqli_fetch_assoc($countRes)['c'];

        $query = mysqli_query($conn, "SELECT id, firstName, lastName, contact, budget, interest, neighborhood, priority FROM lead_buyers WHERE $roleCond $searchCond LIMIT $limit OFFSET $offset");
        if (!$query) fail(mysqli_error($conn));

        while ($row = mysqli_fetch_assoc($query)) {
            $data[] = [
                "id" => $row["id"],
                "name" => $row["firstName"] . " " . $row["lastName"],
                "contact" => $row["contact"],
                "budget" => $row["budget"],
                "interest" => $row["interest"],
                "neighborhood" => $row["neighborhood"],
                "priority" => $row["priority"]
            ];
        }
    }

    elseif ($tab === "offers") {

        session_start();
        $currentRole = $_SESSION['role'] ?? '';
        $agentID     = getSessionAgentId();

        // Offers has no agent column of its own, but it's linked to
        // property_listings, which does — scope by the property's owning agent.
        $roleCond = ($currentRole === 'admin') ? "1=1" : "pl.agentID = $agentID";

        $countRes = mysqli_query($conn, "
            SELECT COUNT(*) AS c
            FROM offers o
            LEFT JOIN property_listings pl ON o.propertyID = pl.id
            WHERE $roleCond
        ");
        if (!$countRes) fail(mysqli_error($conn));
        $total = mysqli_fetch_assoc($countRes)['c'];

        $query = mysqli_query($conn, "
            SELECT o.id, o.amount, o.status,
                o.propertyID, o.leadID,
                pl.address AS property,
                CONCAT(lb.firstName, ' ', lb.lastName) AS buyer
            FROM offers o
            LEFT JOIN property_listings pl ON o.propertyID = pl.id
            LEFT JOIN lead_buyers lb ON o.leadID = lb.id
            WHERE $roleCond
            LIMIT $limit OFFSET $offset
        ");
        if (!$query) fail(mysqli_error($conn));

        while ($row = mysqli_fetch_assoc($query)) {
            $data[] = [
        "id" => $row["id"],
        "amount" => $row["amount"],
        "status" => $row["status"],
        "propertyID" => $row["propertyID"],
        "leadID" => $row["leadID"],
        "property" => $row["property"],
        "buyer" => $row["buyer"]
    ];
        }
    }

    elseif ($tab === "agents") {

        $countRes = mysqli_query($conn, "SELECT COUNT(*) AS c FROM agents");
        if (!$countRes) fail(mysqli_error($conn));
        $total = mysqli_fetch_assoc($countRes)['c'];

        $query = mysqli_query($conn, "
                SELECT
                    a.agentID,
                    a.firstName,
                    a.lastName,
                    a.email,
                    a.phone,
                    a.licenseNo,
                    a.licenseExpiry,
                    a.status,
                    a.requirementFile,
                    COUNT(pl.id) AS propertyCount
                FROM agents a
                LEFT JOIN property_listings pl
                    ON a.agentID = pl.agentID
                    AND pl.deleted_at IS NULL
                GROUP BY
                    a.agentID,
                    a.firstName,
                    a.lastName,
                    a.email,
                    a.phone,
                    a.licenseNo,
                    a.licenseExpiry,
                    a.status,
                    a.requirementFile
                LIMIT $limit OFFSET $offset
            ");
        if (!$query) fail(mysqli_error($conn));

        while ($row = mysqli_fetch_assoc($query)) {
                    $data[] = [
                        "id"              => $row["agentID"],
                        "firstName"       => $row["firstName"],
                        "lastName"        => $row["lastName"],
                        "name"            => $row["firstName"] . " " . $row["lastName"],
                        "email"           => $row["email"],
                        "contact"         => $row["phone"],
                        "licenseNo"       => $row["licenseNo"],
                        "licenseExpiry"   => $row["licenseExpiry"],
                        "status"          => $row["status"],
                        "requirementFile" => $row["requirementFile"],
                        "propertyCount"   => $row["propertyCount"]
                ];
        }
    }

    elseif ($tab === "trash") {

    $countRes = mysqli_query(
        $conn,
        "SELECT COUNT(*) AS c
         FROM property_listings
         WHERE deleted_at IS NOT NULL"
    );

    if (!$countRes) fail(mysqli_error($conn));

    $total = mysqli_fetch_assoc($countRes)['c'];

    $query = mysqli_query($conn,"
        SELECT
            id,
            address,
            location,
            price,
            status,
            deleted_at
        FROM property_listings
        WHERE deleted_at IS NOT NULL
        ORDER BY deleted_at DESC
        LIMIT $limit OFFSET $offset
    ");

    if (!$query) fail(mysqli_error($conn));

    while ($row = mysqli_fetch_assoc($query)) {
        $data[] = $row;
    }
}

    elseif ($tab === "audit") {
    $countRes = mysqli_query($conn, "SELECT COUNT(*) AS c FROM property_audit");
    $total = mysqli_fetch_assoc($countRes)['c'];

    $query = mysqli_query($conn, "
        SELECT pa.*, pl.address 
        FROM property_audit pa
        LEFT JOIN property_listings pl ON pa.propertyID = pl.id
        ORDER BY pa.changedAt DESC
        LIMIT $limit OFFSET $offset
    ");

    while ($row = mysqli_fetch_assoc($query)) {
        $data[] = $row;
    }
    ob_clean();
    echo json_encode(["success" => true, "data" => $data, "total" => $total]);
    exit;
}

    else {
        fail("Invalid tab");
    }

    ob_clean();
    echo json_encode([
        "data"  => $data,
        "total" => (int)$total,
        "page"  => $page,
        "limit" => $limit
    ]);
    ?>