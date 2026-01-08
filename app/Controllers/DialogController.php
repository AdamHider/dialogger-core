<?php

namespace App\Controllers;

use CodeIgniter\RESTful\ResourceController;
use App\Models\DialogModel;
use App\Services\DialogService;

class DialogController extends ResourceController
{
    protected $modelName = 'App\Models\DialogModel';
    protected $format    = 'json';
    protected $dialogService;

    public function __construct()
    {
        $this->dialogService = new DialogService();
    }

    /**
     * Получить список всех диалогов
     * GET /dialog
     */
    public function index()
    {
        $filters = $this->request->getGet();
        $dialogs = $this->model->applyFilters($filters)->findAll();

        foreach ($dialogs as &$dialog) {
            // Превращаем компактный маркап из БД в богатый объект для Vue
            $dialog['data'] = $this->dialogService->process($dialog['data']);
        }

        return $this->respond($dialogs);
    }

    /**
     * Получить один диалог по ID
     * GET /dialog/{id}
     */
    public function show($id = null)
    {
        $dialog = $this->model->find($id);

        if (!$dialog) {
            return $this->failNotFound("Диалог с ID $id не найден");
        }

        $dialog['data'] = $this->dialogService->process($dialog['data']);

        return $this->respond($dialog);
    }

    /**
     * Создать новый диалог
     * POST /dialog
     * Body: { "category_id": 1, "title": "...", "data": "[...]" }
     */
    public function create()
    {
        $input = $this->request->getJSON(true);

        // Базовая валидация
        if (!$this->validate([
            'title' => 'required|min_length[3]',
            'data'  => 'required' // Здесь ожидаем JSON-строку с маркапом
        ])) {
            return $this->failValidationErrors($this->validator->getErrors());
        }

        $dbData = [
            'category_id' => $input['category_id'] ?? null,
            'title'       => $input['title'],
            'description' => $input['description'] ?? '',
            // В базу сохраняем чистый маркап, без лишних ID и связей
            'data'        => is_array($input['data']) ? json_encode($input['data'], JSON_UNESCAPED_UNICODE) : $input['data']
        ];

        $id = $this->model->insert($dbData);

        if (!$id) {
            return $this->fail('Ошибка при сохранении в БД');
        }

        return $this->respondCreated(['id' => $id, 'message' => 'Created successfully']);
    }

    /**
     * Обновить диалог
     * PUT /dialog/{id}
     */
    public function update($id = null)
    {
        if (!$this->model->find($id)) {
            return $this->failNotFound();
        }

        $input = $this->request->getJSON(true);
        
        // Если прилетел массив в data, кодируем его в JSON-строку для БД
        if (isset($input['data']) && is_array($input['data'])) {
            $input['data'] = json_encode($input['data'], JSON_UNESCAPED_UNICODE);
        }

        if ($this->model->update($id, $input)) {
            return $this->respond(['message' => 'Updated successfully']);
        }

        return $this->fail('Update failed');
    }

    /**
     * Удалить диалог
     * DELETE /dialog/{id}
     */
    public function delete($id = null)
    {
        if ($this->model->delete($id)) {
            return $this->respondDeleted(['message' => "Deleted ID $id"]);
        }

        return $this->fail('Delete failed');
    }
}