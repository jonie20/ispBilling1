<?php

declare(strict_types=1);

/**
 * Support ticket lifecycle and the reply thread underneath it. Customer
 * self-service ticket creation (the "Customer can: Open Ticket..." spec
 * bullet) lands in the Customer Portal module — for now, staff create
 * tickets on a customer's behalf (e.g. from a phone call), which is the
 * realistic flow until that portal exists. Everything else — status
 * tracking, technician assignment, replies, completion notes with GPS —
 * is fully built here.
 */
class SupportTicket
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * @return array{success: bool, id?: int, errors?: array<string,string>}
     */
    public function create(array $data, ?int $createdBy): array
    {
        $errors = $this->validate($data);
        if ($errors) {
            return ['success' => false, 'errors' => $errors];
        }

        $ticketNumber = $this->generateTicketNumber();

        $stmt = $this->db->prepare(
            'INSERT INTO support_tickets
                (ticket_number, customer_id, assigned_technician_id, category, subject, description,
                 screenshot, priority, status, gps_lat, gps_lng)
             VALUES
                (:ticket_number, :customer_id, :assigned_technician_id, :category, :subject, :description,
                 :screenshot, :priority, "open", :gps_lat, :gps_lng)'
        );
        $stmt->execute([
            'ticket_number' => $ticketNumber,
            'customer_id' => (int) $data['customer_id'],
            'assigned_technician_id' => $data['assigned_technician_id'] ?: null,
            'category' => $data['category'] ?? 'other',
            'subject' => trim($data['subject']),
            'description' => trim($data['description']),
            'screenshot' => $data['screenshot'] ?? null,
            'priority' => $data['priority'] ?? 'medium',
            'gps_lat' => !empty($data['gps_lat']) ? $data['gps_lat'] : null,
            'gps_lng' => !empty($data['gps_lng']) ? $data['gps_lng'] : null,
        ]);

        $id = (int) $this->db->lastInsertId();
        Logger::log($createdBy, 'ticket_created', 'support', "Created ticket $ticketNumber");

        return ['success' => true, 'id' => $id];
    }

    public function assign(int $ticketId, ?int $technicianId, ?int $updatedBy): bool
    {
        $stmt = $this->db->prepare('UPDATE support_tickets SET assigned_technician_id = :tech WHERE id = :id');
        $stmt->execute(['tech' => $technicianId, 'id' => $ticketId]);

        Logger::log($updatedBy, 'ticket_assigned', 'support', "Ticket #$ticketId assigned to technician #" . ($technicianId ?? 'none'));

        return true;
    }

    /**
     * @return array{success: bool, message?: string}
     */
    public function updateStatus(int $ticketId, string $status, ?int $updatedBy): array
    {
        if (!in_array($status, ['open', 'in_progress', 'resolved', 'closed'], true)) {
            return ['success' => false, 'message' => 'Invalid status.'];
        }

        $ticket = $this->find($ticketId);
        if (!$ticket) {
            return ['success' => false, 'message' => 'Ticket not found.'];
        }

        $stmt = $this->db->prepare('UPDATE support_tickets SET status = :status WHERE id = :id');
        $stmt->execute(['status' => $status, 'id' => $ticketId]);

        Logger::log($updatedBy, 'ticket_status_changed', 'support', "Ticket {$ticket['ticket_number']} set to $status");

        if (in_array($status, ['resolved', 'closed'], true)) {
            try {
                (new SMS())->sendTicketUpdate($ticket, array_merge($ticket, ['status' => $status]));
            } catch (Throwable $e) {
                error_log('SupportTicket::updateStatus — ticket update SMS failed: ' . $e->getMessage());
            }
        }

        return ['success' => true];
    }

    /**
     * Technician on-site completion: notes plus optional GPS coordinates
     * for where the work was actually done.
     */
    public function setCompletion(int $ticketId, string $notes, ?float $gpsLat, ?float $gpsLng, ?int $updatedBy): array
    {
        $ticket = $this->find($ticketId);
        if (!$ticket) {
            return ['success' => false, 'message' => 'Ticket not found.'];
        }

        $stmt = $this->db->prepare(
            'UPDATE support_tickets SET completion_notes = :notes, gps_lat = :lat, gps_lng = :lng WHERE id = :id'
        );
        $stmt->execute(['notes' => $notes, 'lat' => $gpsLat, 'lng' => $gpsLng, 'id' => $ticketId]);

        Logger::log($updatedBy, 'ticket_completion_logged', 'support', "Completion notes added to {$ticket['ticket_number']}");

        return ['success' => true];
    }

    /**
     * @return array{success: bool, id?: int, errors?: array<string,string>}
     */
    public function addReply(int $ticketId, string $authorType, int $authorId, string $message, ?string $attachment, ?int $notifyActorId): array
    {
        if (trim($message) === '') {
            return ['success' => false, 'errors' => ['message' => 'Reply message cannot be empty.']];
        }

        $ticket = $this->find($ticketId);
        if (!$ticket) {
            return ['success' => false, 'errors' => ['general' => 'Ticket not found.']];
        }

        $stmt = $this->db->prepare(
            'INSERT INTO ticket_replies (ticket_id, author_type, author_id, message, attachment)
             VALUES (:ticket_id, :author_type, :author_id, :message, :attachment)'
        );
        $stmt->execute([
            'ticket_id' => $ticketId,
            'author_type' => $authorType,
            'author_id' => $authorId,
            'message' => trim($message),
            'attachment' => $attachment,
        ]);

        $id = (int) $this->db->lastInsertId();
        Logger::log($notifyActorId, 'ticket_reply_added', 'support', "Reply added to {$ticket['ticket_number']}");

        // Staff replying notifies the customer there's an update — the
        // "customer can track status" spec bullet, done via SMS since
        // that's what's built (Module 10) rather than requiring the
        // Customer Portal to exist first.
        if ($authorType === 'staff') {
            try {
                (new SMS())->sendTicketUpdate($ticket, $ticket);
            } catch (Throwable $e) {
                error_log('SupportTicket::addReply — ticket update SMS failed: ' . $e->getMessage());
            }
        }

        return ['success' => true, 'id' => $id];
    }

    public function find(int $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT t.*, c.full_name, c.account_number, c.phone, c.email,
                    u.full_name AS technician_name
             FROM support_tickets t
             INNER JOIN customers c ON c.id = t.customer_id
             LEFT JOIN users u ON u.id = t.assigned_technician_id
             WHERE t.id = :id LIMIT 1'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function replies(int $ticketId): array
    {
        $stmt = $this->db->prepare(
            'SELECT r.*,
                    CASE WHEN r.author_type = "staff" THEN u.full_name ELSE c.full_name END AS author_name
             FROM ticket_replies r
             LEFT JOIN users u ON u.id = r.author_id AND r.author_type = "staff"
             LEFT JOIN customers c ON c.id = r.author_id AND r.author_type = "customer"
             WHERE r.ticket_id = :id
             ORDER BY r.created_at ASC'
        );
        $stmt->execute(['id' => $ticketId]);
        return $stmt->fetchAll();
    }

    /**
     * @return array{rows: array, total: int}
     */
    public function search(
        string $keyword = '',
        string $status = '',
        string $priority = '',
        int $technicianId = 0,
        int $page = 1,
        int $perPage = 20
    ): array {
        $conditions = [];
        $params = [];

        if ($keyword !== '') {
            $conditions[] = '(t.ticket_number LIKE :kw1 OR t.subject LIKE :kw2 OR c.full_name LIKE :kw3)';
            $like = '%' . $keyword . '%';
            $params['kw1'] = $like;
            $params['kw2'] = $like;
            $params['kw3'] = $like;
        }
        if ($status !== '') {
            $conditions[] = 't.status = :status';
            $params['status'] = $status;
        }
        if ($priority !== '') {
            $conditions[] = 't.priority = :priority';
            $params['priority'] = $priority;
        }
        if ($technicianId > 0) {
            $conditions[] = 't.assigned_technician_id = :tech';
            $params['tech'] = $technicianId;
        }

        $where = $conditions ? 'WHERE ' . implode(' AND ', $conditions) : '';
        $offset = max(0, ($page - 1) * $perPage);

        $countStmt = $this->db->prepare(
            "SELECT COUNT(*) FROM support_tickets t INNER JOIN customers c ON c.id = t.customer_id $where"
        );
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $sql = "SELECT t.id, t.ticket_number, t.subject, t.category, t.priority, t.status, t.created_at,
                       c.full_name, c.account_number, u.full_name AS technician_name
                FROM support_tickets t
                INNER JOIN customers c ON c.id = t.customer_id
                LEFT JOIN users u ON u.id = t.assigned_technician_id
                $where
                ORDER BY FIELD(t.priority, 'urgent','high','medium','low'), t.created_at DESC
                LIMIT :limit OFFSET :offset";
        $stmt = $this->db->prepare($sql);
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        $stmt->bindValue('limit', $perPage, PDO::PARAM_INT);
        $stmt->bindValue('offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        return ['rows' => $stmt->fetchAll(), 'total' => $total];
    }

    // -------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------

    private function generateTicketNumber(): string
    {
        do {
            $candidate = 'TKT-' . date('ymd') . '-' . str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT);
            $stmt = $this->db->prepare('SELECT id FROM support_tickets WHERE ticket_number = :n LIMIT 1');
            $stmt->execute(['n' => $candidate]);
        } while ($stmt->fetch());

        return $candidate;
    }

    /**
     * @return array<string,string>
     */
    private function validate(array $data): array
    {
        $errors = [];

        if (empty($data['customer_id'])) {
            $errors['customer_id'] = 'Select a customer.';
        }
        if (empty(trim($data['subject'] ?? ''))) {
            $errors['subject'] = 'Subject is required.';
        }
        if (empty(trim($data['description'] ?? ''))) {
            $errors['description'] = 'Description is required.';
        }

        return $errors;
    }
}
