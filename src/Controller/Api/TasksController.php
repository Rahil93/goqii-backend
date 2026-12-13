<?php
declare(strict_types=1);

namespace App\Controller\Api;

use App\Model\Entity\Task;
use App\Model\Table\TasksTable;
use Cake\Http\Exception\NotFoundException;
use Cake\Http\Response;
use Cake\ORM\Query\SelectQuery;

/**
 * Tasks REST API.
 *
 * Users with the `user` role only see and manage their own tasks; admins see
 * and manage all tasks. Ownership of single-task routes for non-admins is
 * enforced by AuthorizationMiddleware (`Permissions.owned.Tasks`), and the
 * list is scoped here.
 */
class TasksController extends ApiController
{
    /**
     * Fields a client may set on create/edit (admins may additionally set owner_id).
     *
     * @var list<string>
     */
    protected const EDITABLE_FIELDS = ['title', 'description', 'status', 'priority', 'due_date'];

    /**
     * List tasks, paginated and optionally filtered by status.
     *
     * GET /api/tasks?page=1&limit=10&status=todo&sort=due_date&direction=asc
     * Admins may also filter with `owner_id`.
     *
     * @return Response
     */
    public function index(): Response
    {
        $this->request->allowMethod('get');

        $query = $this->baseQuery();

        if (!$this->isAdmin()) {
            $query->where(['Tasks.owner_id' => $this->identity()->id]);
        } else {
            $ownerId = $this->request->getQuery('owner_id');
            if ($ownerId !== null && $ownerId !== '') {
                if (!is_string($ownerId) || !ctype_digit($ownerId)) {
                    return $this->json([
                        'success' => false,
                        'message' => 'Validation failed',
                        'errors' => ['owner_id' => ['integer' => 'owner_id must be an integer']],
                    ], 422);
                }
                $query->where(['Tasks.owner_id' => (int)$ownerId]);
            }
        }

        $status = $this->request->getQuery('status');
        if ($status !== null && $status !== '') {
            if (!in_array($status, TasksTable::STATUSES, true)) {
                return $this->json([
                    'success' => false,
                    'message' => 'Validation failed',
                    'errors' => ['status' => [
                        'inList' => 'Status must be one of: ' . implode(', ', TasksTable::STATUSES),
                    ]],
                ], 422);
            }
            $query->where(['Tasks.status' => $status]);
        }

        try {
            $tasks = $this->paginate($query, [
                'limit' => 10,
                'maxLimit' => 100,
                'order' => ['Tasks.created' => 'desc', 'Tasks.id' => 'desc'],
                'sortableFields' => ['id', 'title', 'status', 'priority', 'due_date', 'created', 'updated'],
            ]);
        } catch (NotFoundException) {
            return $this->notFound('Page not found');
        }

        return $this->json([
            'success' => true,
            'message' => 'Tasks retrieved successfully',
            'data' => iterator_to_array($tasks->items(), false),
            'pagination' => [
                'page' => $tasks->currentPage(),
                'limit' => $tasks->perPage(),
                'total' => $tasks->totalCount(),
                'pages' => $tasks->pageCount(),
                'has_next' => $tasks->hasNextPage(),
                'has_prev' => $tasks->hasPrevPage(),
            ],
        ]);
    }

    /**
     * Show a single task.
     *
     * GET /api/tasks/{id}
     *
     * @param string $id Task id
     * @return Response
     */
    public function view(string $id): Response
    {
        $this->request->allowMethod('get');

        $task = $this->findTask($id);
        if ($task === null) {
            return $this->notFound('Task not found');
        }

        return $this->json(['success' => true, 'message' => 'Task retrieved successfully', 'data' => $task]);
    }

    /**
     * Create a task. It is owned by the current user unless an admin passes `owner_id`.
     *
     * POST /api/tasks
     * Body: {"title": "", "description": "", "status": "", "priority": "", "due_date": "", "owner_id": 1}
     *
     * @return Response
     */
    public function add(): Response
    {
        $this->request->allowMethod('post');

        $tasks = $this->fetchTable('Tasks');
        $task = $tasks->newEntity((array)$this->request->getData(), [
            'fields' => $this->editableFields(),
        ]);
        if ($task->get('owner_id') === null) {
            $task->set('owner_id', $this->identity()->id);
        }

        if ($task->hasErrors() || !$tasks->save($task)) {
            return $this->validationError($task);
        }

        return $this->json([
            'success' => true,
            'message' => 'Task created successfully',
            'data' => $this->findTask((string)$task->id),
        ], 201);
    }

    /**
     * Update a task. Only admins may change `owner_id`.
     *
     * PUT|PATCH /api/tasks/{id}
     *
     * @param string $id Task id
     * @return Response
     */
    public function edit(string $id): Response
    {
        $this->request->allowMethod(['put', 'patch']);

        return $this->patchAndSave(
            $id,
            (array)$this->request->getData(),
            $this->editableFields(),
            'Task updated successfully',
        );
    }

    /**
     * Update only the status of a task.
     *
     * PATCH|PUT /api/tasks/{id}/status
     * Body: {"status": "in-progress"}
     *
     * @param string $id Task id
     * @return Response
     */
    public function updateStatus(string $id): Response
    {
        $this->request->allowMethod(['patch', 'put']);

        $status = $this->request->getData('status');
        if ($status === null || $status === '') {
            return $this->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => ['status' => ['_required' => 'This field is required']],
            ], 422);
        }

        return $this->patchAndSave($id, ['status' => $status], ['status'], 'Task status updated successfully');
    }

    /**
     * Delete a task.
     *
     * DELETE /api/tasks/{id}
     *
     * @param string $id Task id
     * @return Response
     */
    public function delete(string $id): Response
    {
        $this->request->allowMethod('delete');

        $tasks = $this->fetchTable('Tasks');
        $task = $tasks->find()->where(['Tasks.id' => (int)$id])->first();
        if ($task === null) {
            return $this->notFound('Task not found');
        }

        if (!$tasks->delete($task)) {
            return $this->json(['success' => false, 'message' => 'Task could not be deleted'], 500);
        }

        return $this->json(['success' => true, 'message' => 'Task deleted successfully']);
    }

    /**
     * Patch a task with the given fields, save it, and return the updated task.
     *
     * @param string $id Task id
     * @param array<string, mixed> $data Data to patch
     * @param list<string> $fields Fields allowed to be patched
     * @param string $message Success message
     * @return Response
     */
    protected function patchAndSave(string $id, array $data, array $fields, string $message): Response
    {
        $tasks = $this->fetchTable('Tasks');
        $task = $tasks->find()->where(['Tasks.id' => (int)$id])->first();
        if (!$task instanceof Task) {
            return $this->notFound('Task not found');
        }

        $task = $tasks->patchEntity($task, $data, ['fields' => $fields]);
        if ($task->hasErrors() || !$tasks->save($task)) {
            return $this->validationError($task);
        }

        return $this->json([
            'success' => true,
            'message' => $message,
            'data' => $this->findTask($id),
        ]);
    }

    /**
     * Tasks query including a safe subset of the owner's fields.
     *
     * @return SelectQuery
     */
    protected function baseQuery(): SelectQuery
    {
        return $this->fetchTable('Tasks')->find()
            ->contain(['Users' => fn(SelectQuery $q) => $q->select([
                'Users.id', 'Users.firstname', 'Users.lastname', 'Users.email',
            ])]);
    }

    /**
     * @param string $id Task id
     * @return Task|null
     */
    protected function findTask(string $id): ?Task
    {
        /** @var Task|null */
        return $this->baseQuery()->where(['Tasks.id' => (int)$id])->first();
    }

    /**
     * Fields the current user may set on create/edit.
     *
     * @return list<string>
     */
    protected function editableFields(): array
    {
        return $this->isAdmin() ? [...self::EDITABLE_FIELDS, 'owner_id'] : self::EDITABLE_FIELDS;
    }
}
