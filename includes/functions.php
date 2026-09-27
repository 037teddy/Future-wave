<?php
/**
 * Core system logic shared across client/designer/admin pages.
 */

/**
 * Finds the best designer for a given service and assigns the request to them.
 *
 * Matching rule (kept simple and explainable, easy to tune later):
 *  1. Only consider active designers whose `specialization` covers this service
 *     (a designer with specialization 'both' is eligible for every service).
 *  2. Among eligible designers, pick the one with the fewest currently "open"
 *     jobs (status not in completed/paid), i.e. the lightest workload.
 *  3. Ties are broken by whoever was registered first (id ASC), for consistency.
 *
 * @return int|null the assigned designer's user id, or null if none available
 */
function assign_designer($conn, $service_id) {
    // Get the service name so we can match it against designer specialization
    $stmt = $conn->prepare('SELECT name FROM services WHERE id = ?');
    $stmt->bind_param('i', $service_id);
    $stmt->execute();
    $service = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$service) {
        return null;
    }

    // Map service name to a specialization tag (matches what admin sets on designer accounts)
    $tag = (stripos($service['name'], 'logo') !== false) ? 'logo' : 'business_card';

    $sql = "
        SELECT u.id,
               COUNT(dr.id) AS open_jobs
        FROM users u
        LEFT JOIN design_requests dr
               ON dr.designer_id = u.id
              AND dr.status NOT IN ('paid', 'completed')
        WHERE u.role = 'designer'
          AND u.status = 'active'
          AND (u.specialization = ? OR u.specialization = 'both')
        GROUP BY u.id
        ORDER BY open_jobs ASC, u.id ASC
        LIMIT 1
    ";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param('s', $tag);
    $stmt->execute();
    $result = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return $result['id'] ?? null;
}

/**
 * Human-readable label for a request status, used across client/designer/admin views.
 */
function status_label($status) {
    $labels = [
        'pending_assignment' => 'Waiting for designer assignment',
        'assigned'           => 'Assigned to designer',
        'in_progress'        => 'Design in progress',
        'preview_ready'      => 'Preview ready for review',
        'revision_requested' => 'Revision requested',
        'approved'           => 'Approved - awaiting payment',
        'payment_pending'    => 'Payment pending confirmation',
        'paid'               => 'Paid',
        'completed'          => 'Completed',
    ];
    return $labels[$status] ?? ucfirst(str_replace('_', ' ', $status));
}

/**
 * Updates a design request's status and touches updated_at.
 */
function update_request_status($conn, $request_id, $status) {
    $stmt = $conn->prepare('UPDATE design_requests SET status = ? WHERE id = ?');
    $stmt->bind_param('si', $status, $request_id);
    $stmt->execute();
    $stmt->close();
}

/**
 * Confirms whether a request has been paid - this is the single source of truth
 * the download page checks before releasing the final file.
 */
function is_request_paid($conn, $request_id) {
    $stmt = $conn->prepare("SELECT id FROM payments WHERE request_id = ? AND status = 'paid' LIMIT 1");
    $stmt->bind_param('i', $request_id);
    $stmt->execute();
    $paid = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return (bool) $paid;
}
