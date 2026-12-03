<?php
declare(strict_types=1);

namespace App\Controller;

use App\Service\HeartEventAccess;
use App\Service\HeartEventFiles;
use Cake\Http\Exception\ForbiddenException;
use Cake\Http\Exception\NotFoundException;

#[\AllowDynamicProperties]
class HearteventsController extends AppController
{
    public array $paginate = ['limit' => 30, 'order' => ['Heartevents.season_year' => 'DESC', 'Heartevents.id' => 'DESC']];

    public function initialize(): void
    {
        parent::initialize();
        $this->loadComponent('Flash');
        $this->loadModel('Users');
        $this->loadModel('Conventionregistrations');
    }

    public function viewlist()
    {
        $this->request->allowMethod(['get', 'post']);
        $login = $this->userLoginCheck();
        if ($login !== true) {
            return $login;
        }
        [$user, $registration, $studentIds] = $this->accessContext();
        $this->viewBuilder()->setLayout('home');
        $this->set('title_for_layout', 'Events of the Heart' . TITLE_FOR_PAGES);
        $this->set('active_cr_eventsheart', 'active');
        $this->set('userDetails', $user);
        if ($this->request->getData('action') !== null) {
            throw new ForbiddenException('Bulk changes to Events of the Heart are not supported.');
        }

        $keyword = (string)$this->request->getData('Heartevents.keyword', $this->request->getQuery('keyword', ''));
        foreach ((array)$this->request->getParam('pass', []) as $value) {
            if (str_starts_with((string)$value, 'keyword:')) {
                $keyword = urldecode(substr($value, 8));
            }
        }
        $keyword = trim($keyword);
        $query = $this->Heartevents->find()->contain(['Conventions', 'Students', 'Uploadeduser'])
            ->where($this->recordScope($user, $registration, $studentIds));
        if ($keyword !== '') {
            $query->where(['Heartevents.mediafile_title LIKE' => '%' . $keyword . '%']);
        }
        $this->set('keyword', $keyword);
        $this->set('separator', $keyword !== '' ? 'keyword:' . urlencode($keyword) : '');
        $this->set('heartevents', $this->paginate($query));
        if ($this->request->is('ajax')) {
            $this->viewBuilder()->disableAutoLayout();
            $this->viewBuilder()->setTemplatePath('element/Heartevents');
        }
    }

    public function addnew()
    {
        $this->request->allowMethod(['get', 'post']);
        $login = $this->userLoginCheck();
        if ($login !== true) {
            return $login;
        }
        [$user, $registration, $studentIds] = $this->accessContext();
        $this->viewBuilder()->setLayout('home');
        $this->set('title_for_layout', 'Add Events of the Heart ' . TITLE_FOR_PAGES);
        $this->set('active_cr_eventsheart', 'active');
        $this->set('userDetails', $user);
        $students = $this->Users->find()->where(['Users.id IN' => $studentIds ?: [0], 'Users.status !=' => 2])
            ->orderBy(['Users.first_name' => 'ASC'])->all();
        $studentSchoolDD = [];
        foreach ($students as $student) {
            $studentSchoolDD[$student->id] = trim($student->first_name . ' ' . $student->middle_name . ' ' . $student->last_name);
        }
        $this->set('studentSchoolDD', $studentSchoolDD);
        $heartevents = $this->Heartevents->newEmptyEntity();
        if ($this->request->is('post')) {
            $studentId = filter_var($this->request->getData('Heartevents.student_id'), FILTER_VALIDATE_INT);
            if (!$studentId || !array_key_exists($studentId, $studentSchoolDD)) {
                throw new ForbiddenException('Choose a student registered with your school and assigned to you.');
            }
            $title = trim((string)$this->request->getData('Heartevents.mediafile_title', ''));
            $upload = $this->request->getUploadedFile('Heartevents.event_document');
            $files = new HeartEventFiles();
            $stored = null;
            try {
                if ($title === '' || mb_strlen($title) > 255 || $upload === null) {
                    throw new \DomainException('Choose a document and enter a title of at most 255 characters.');
                }
                $stored = $files->store($upload);
                $heartevents->set([
                    'student_id' => $studentId,
                    'mediafile_title' => $title,
                    'mediafile_original_file_name' => $stored['original_name'],
                    'mediafile_file_system_name' => $stored['stored_name'],
                    'slug' => 'events-heart-' . bin2hex(random_bytes(16)),
                    'conventionregistration_id' => (int)$registration['id'],
                    'convention_id' => (int)$registration['convention_id'],
                    'user_id' => (int)$registration['user_id'],
                    'season_id' => (int)$registration['season_id'],
                    'season_year' => (int)$registration['season_year'],
                    'uploaded_by_user_id' => (int)$user->id,
                    'created' => date('Y-m-d H:i:s'),
                    'modified' => date('Y-m-d H:i:s'),
                ]);
                $this->Heartevents->saveOrFail($heartevents);
            } catch (\DomainException $error) {
                $this->Flash->error($error->getMessage());
                $this->set('heartevents', $heartevents);
                return;
            } catch (\Exception $error) {
                if ($stored !== null) {
                    $files->remove($stored['stored_name']);
                }
                $this->log('Events of the Heart upload failed: ' . $error->getMessage(), 'error');
                $this->Flash->error('The document could not be saved. Please try again or contact the Events team.');
                $this->set('heartevents', $heartevents);
                return;
            }
            $this->Flash->success('Events of the heart saved successfully.');
            return $this->redirect(['action' => 'viewlist']);
        }
        $this->set('heartevents', $heartevents);
    }

    public function download($slug = null)
    {
        $this->request->allowMethod(['get']);
        $login = $this->userLoginCheck();
        if ($login !== true) {
            return $login;
        }
        [$user, $registration, $studentIds] = $this->accessContext();
        $record = $this->Heartevents->find()
            ->where($this->recordScope($user, $registration, $studentIds))
            ->where(['Heartevents.slug' => $slug])->first();
        if (!$record) {
            throw new NotFoundException('Document not found.');
        }
        return $this->getResponse()
            ->withHeader('X-Content-Type-Options', 'nosniff')
            ->withFile((new HeartEventFiles())->path((string)$record->mediafile_file_system_name), [
                'download' => true, 'name' => (string)$record->mediafile_original_file_name,
            ])->withType('application/octet-stream');
    }

    public function removedocument($slug = null)
    {
        $this->request->allowMethod(['post']);
        $login = $this->userLoginCheck();
        if ($login !== true) {
            return $login;
        }
        [$user, $registration, $studentIds] = $this->accessContext();
        if ($user->user_type !== 'School') {
            throw new ForbiddenException('Only the school can remove documents.');
        }
        $record = $this->Heartevents->find()
            ->where($this->recordScope($user, $registration, $studentIds))
            ->where(['Heartevents.slug' => $slug])->first();
        if (!$record) {
            throw new NotFoundException('Document not found.');
        }
        $this->Heartevents->deleteOrFail($record);
        (new HeartEventFiles())->remove((string)$record->mediafile_file_system_name);
        $this->Flash->success('Events of the heart removed successfully.');
        return $this->redirect(['action' => 'viewlist']);
    }

    private function accessContext(): array
    {
        $this->setResponse($this->getResponse()->withHeader('Cache-Control', 'private, no-store, max-age=0'));
        $session = $this->request->getSession();
        $userId = (int)$session->read('user_id');
        $access = new HeartEventAccess($this->Conventionregistrations->getConnection());
        try {
            $registration = $access->registration((int)$session->read('sess_selected_convention_registration_id'), $userId);
        } catch (ForbiddenException $error) {
            $session->delete('sess_selected_convention_registration_id');
            $session->delete('sess_selected_convention_id');
            $this->Flash->error('Please choose a convention registration belonging to your school.');
            throw $error;
        }
        $user = $this->Users->get($userId);
        $studentIds = $access->studentIds($registration, $userId, (string)$user->user_type);

        return [$user, $registration, $studentIds];
    }

    private function recordScope($user, array $registration, array $studentIds): array
    {
        $scope = [
            'Heartevents.conventionregistration_id' => (int)$registration['id'],
            'Heartevents.user_id' => (int)$registration['user_id'],
            'Heartevents.student_id IN' => $studentIds ?: [0],
        ];
        if ($user->user_type === 'Teacher_Parent') {
            $scope['Heartevents.uploaded_by_user_id'] = (int)$user->id;
        }
        return $scope;
    }
}
