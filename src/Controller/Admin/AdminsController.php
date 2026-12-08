<?php

namespace App\Controller\Admin;

use App\Controller\AppController;
use Cake\Core\Configure;
use Cake\Core\Configure\Engine\PhpConfig;
use App\Utility\LegacyEmail as Email;

#[\AllowDynamicProperties]
class AdminsController extends AppController {

    public array $paginate = ['limit' => 1];
    public $components = array('PImage');

    public function initialize(): void {
        parent::initialize();
        $this->loadComponent('Flash');
		
        $this->Emailtemplates = $this->loadModel('Emailtemplates');
        $this->Users = $this->loadModel('Users');
        $this->Seasons = $this->loadModel('Seasons');
        $this->Conventionseasons = $this->loadModel('Conventionseasons');
        $this->Events = $this->loadModel('Events');
        $this->Conventions = $this->loadModel('Conventions');
        $this->Divisions = $this->loadModel('Divisions');
        $this->Settings = $this->loadModel('Settings');
        $this->Transactions = $this->loadModel('Transactions');
        $this->Conventionregistrations = $this->loadModel('Conventionregistrations');
        $this->Conventionregistrationstudents = $this->loadModel('Conventionregistrationstudents');
        $this->Conventionregistrationteachers = $this->loadModel('Conventionregistrationteachers');
        $this->Conventionseasonevents = $this->loadModel('Conventionseasonevents');
		$this->Schedulingtimings = $this->loadModel('Schedulingtimings');
        $this->Schedulings = $this->loadModel('Schedulings');
        $this->Crstudentevents = $this->loadModel('Crstudentevents');
        $this->Eventsubmissions = $this->loadModel('Eventsubmissions');
		$this->Judgeevaluations = $this->loadModel('Judgeevaluations');
    }

    public function login() {
        $this->set('title', ADMIN_TITLE . 'Admin Login');
        $this->viewBuilder()->setLayout('admin_login');
        $this->expireLegacyAdminPasswordCookie();

        // Updated to use getSession()
        $loggedAdminId = $this->request->getSession()->read('admin_id');
        if ($loggedAdminId) {
            return $this->redirect(['action' => 'dashboard']);
        }

        $admin = $this->Admins->newEntity([]);

        if ($this->request->is('post')) {
            $postData = $this->request->getData();

            $admin = $this->Admins->patchEntity($admin, $postData);
            if (count($admin->getErrors()) == 0) {
                $userName = $this->request->getData('Admins.username');
                $password = $this->request->getData('Admins.password');

                $adminInfo = $this->Admins->find()
                    ->where(['Admins.username' => $userName])
                    ->first();

                if ($adminInfo) {
                    if ($adminInfo->status == 0) {
                        $this->Flash->error('Your account got temporary disabled.');
                    } elseif (crypt($password, $adminInfo->password) == $adminInfo->password) {

                        if ($this->request->getData('Admins.remember') !== null && $this->request->getData('Admins.remember') == '1') {
                            $this->setRememberedAdminUsername($userName);
                        } else {
                            $this->clearRememberedAdminUsername();
                        }

                        // Updated to use getSession()
                        $this->request->getSession()->write('admin_id', $adminInfo->id);
                        $this->request->getSession()->write('admin_username', $userName);

                        return $this->redirect(['action' => 'dashboard']);
                    } else {
                        $this->Flash->error('Invalid username or password.');
                    }
                } else {
                    $this->Flash->error('Invalid username or password.');
                }
            } else {
                $this->Flash->error('Please below listed errors.');
            }
        } else {
            if (isset($_COOKIE["admin_username"]) && $_COOKIE["admin_username"] !== '') {
                $admin = $this->Admins->newEntity([
                    'username' => $_COOKIE["admin_username"],
                    'remember' => 1
                ]);
            }
        }

        $this->set('admin', $admin);
    }

    public function forgotPassword() {
        $this->set('title', ADMIN_TITLE . 'Forgot Password');
        $this->viewBuilder()->setLayout('admin_login');

        $admin = $this->Admins->newEntity([]);
        if ($this->request->is('post')) {
            $admin = $this->Admins->patchEntity($admin, $this->request->getData(), ['validate' => 'forgotPassword']);
            if (count($admin->getErrors()) == 0) {
                $email = $this->request->getData('Admins.email');
                $adminInfo = $this->Admins->find()->where(['Admins.email' => $email])->first();
                if ($adminInfo) {
                    $new_password = rand(1000000, 999999999);
                    $salt = uniqid(mt_rand(), true);
                    $password = crypt($new_password, '$2a$07$' . $salt . '$');
                    $this->Admins->updateAll(['password' => $password], ['id' => $adminInfo->id]);

                    $username = $adminInfo['username'];
                    $emailId = $adminInfo['email'];
                    
                    $emailtemplateMessage = $this->Emailtemplates->find()->where(['Emailtemplates.id' => '1'])->first();

                    $toRepArray = array('[!email!]', '[!username!]', '[!password!]', '[!HTTP_PATH!]', '[!SITE_TITLE!]');
                    $fromRepArray = array($emailId, $username, $new_password, HTTP_PATH, SITE_TITLE);

                    $subjectToSend = str_replace($toRepArray, $fromRepArray, $emailtemplateMessage['subject']);
                    $messageToSend = str_replace($toRepArray, $fromRepArray, $emailtemplateMessage['template']);

                    $email = new Email();
                    $email->setTemplate('default')
                            ->setLayout('admintemplate');
                    $email->setEmailFormat('html')
                        ->setTo($emailId)
                        ->setFrom([MAIL_FROM => SITE_TITLE])
                        ->setSubject($subjectToSend)
                        ->setViewVars(['content_for_layout' => $messageToSend])
                        ->send();

                    $this->Flash->success('New admin password sent to admin email address.');
                    $this->redirect(['action' => 'login']);
                } else {
                    $this->Flash->error('Invalid email address, please enter correct email address.');
                }
            }
        }
        $this->set('admin', $admin);
    }

    public function logout() {
        $session = $this->request->getSession();
        $session->delete('admin_id');
        $session->delete('admin_username');
        $this->clearRememberedAdminUsername();
        $this->Flash->success('Logout successfully.');
        return $this->redirect(['action' => 'login']);
    }

    private function setRememberedAdminUsername(string $username): void {
        $secureCookie = $this->isSecureRequest();
        $options = [
            'expires' => time() + 60 * 60 * 24 * 100,
            'path' => '/',
            'secure' => $secureCookie,
            'httponly' => true,
            'samesite' => 'Lax',
        ];
        setcookie('admin_username', $username, $options);
    }

    private function clearRememberedAdminUsername(): void {
        $secureCookie = $this->isSecureRequest();
        $options = [
            'expires' => time() - 3600,
            'path' => '/',
            'secure' => $secureCookie,
            'httponly' => true,
            'samesite' => 'Lax',
        ];
        setcookie('admin_username', '', $options);
        setcookie('admin_password', '', $options);
    }

    private function expireLegacyAdminPasswordCookie(): void {
        if (!isset($_COOKIE['admin_password'])) {
            return;
        }

        $options = [
            'expires' => time() - 3600,
            'path' => '/',
            'secure' => $this->isSecureRequest(),
            'httponly' => true,
            'samesite' => 'Lax',
        ];
        setcookie('admin_password', '', $options);
    }

    private function isSecureRequest(): bool {
        $https = strtolower((string)env('HTTPS'));
        if ($https === 'on' || $https === '1') {
            return true;
        }

        return ((string)env('SERVER_PORT')) === '443';
    }

    public function headerchooseconvseas() {
        $admin_header_season_id = $this->request->getData('admin_header_season_id');
		
        if($admin_header_season_id > 0)
        {
            $convSD = $this->Conventionseasons->find()->where(["Conventionseasons.id" =>$admin_header_season_id])->contain(['Conventions'])->first();
			
            if($convSD)
            {
                // Updated to use getSession()
                $this->request->getSession()->write('sess_admin_header_season_id', $admin_header_season_id);
                $this->request->getSession()->write('sess_selected_convention_id', (int)$convSD->convention_id);
				
                return $this->redirect(['controller' => 'conventions', 'action' => 'seasons', $convSD->Conventions['slug']]);
            }
        }
        else
        {
            // Updated to use getSession()
            $this->request->getSession()->write('sess_admin_header_season_id', 0);
            $this->request->getSession()->write('sess_selected_convention_id', 0);
        }
		
        return $this->redirect(['action' => 'dashboard']);
    }
	
    public function dashboard() {
        $this->set('title', ADMIN_TITLE . 'Admin Dashboard');
        $this->viewBuilder()->setLayout('admin');
        $this->set('dashboard', '1');
        $this->set('isDeveloperAdmin', $this->isDeveloperAdmin());

        $allSquad247Submissions = $this->loadSquad247Submissions();
        $this->set('total_squad247', count($allSquad247Submissions));
        $permissionFormService = new \App\Service\PermissionFormSubmissions();
        $this->set('total_permission_forms', count($permissionFormService->all()));
		
        // Updated to use getSession()
        $sess_admin_header_season_id = $this->request->getSession()->read("sess_admin_header_season_id");
        $this->set('sess_admin_header_season_id', $sess_admin_header_season_id);
        if($sess_admin_header_season_id > 0)
        {
            $convSD = $this->Conventionseasons->find()->where(["Conventionseasons.id" =>$sess_admin_header_season_id])->contain(['Conventions'])->first();

            if (!$convSD) {
                $this->Flash->error('Selected convention season was not found.');
                return $this->redirect(['action' => 'dashboard']);
            }
			
            $this->set('conv_season_slug', $convSD->slug);
            $selectedConventionName = trim((string)($convSD->Conventions['name'] ?? ''));
            $this->set('total_squad247', $this->countSquad247SubmissionsForConvention($allSquad247Submissions, $selectedConventionName));
            $this->set('total_permission_forms', count($permissionFormService->forSeason((int)$convSD->id)));
			
            $total_students = $this->Conventionregistrationstudents->find()
                ->select(['student_id'])
                ->where([
                    "convention_id" => $convSD->convention_id,
                    "season_id" => $convSD->season_id,
                    "season_year" => $convSD->season_year,
                    "student_id IS NOT" => null,
                    "student_id >" => 0,
                ])
                ->distinct(['student_id'])
                ->count();
            $this->set('total_students', $total_students);
			
            $total_teachers_parents = $this->Conventionregistrationteachers->find()->where(["convention_id"=> $convSD->convention_id,"season_id"=> $convSD->season_id,"season_year"=> $convSD->season_year])->count();
            $this->set('total_teachers_parents', $total_teachers_parents);

            $this->set('total_count_summary', (int)$total_students + (int)$total_teachers_parents);
			
            $registrationScope = [
                "Conventionregistrations.convention_id" => $convSD->convention_id,
                "Conventionregistrations.season_id" => $convSD->season_id,
                "Conventionregistrations.season_year" => $convSD->season_year,
            ];

            $totalSchools = $this->Conventionregistrations->find()
                ->where($registrationScope)
                ->innerJoinWith('Users', function ($q) {
                    return $q->where(['Users.user_type' => 'School']);
                })
                ->count();
            $this->set('total_schools', $totalSchools);

            $totalJudges = $this->Conventionregistrations->find()
                ->where($registrationScope)
                ->innerJoinWith('Users', function ($q) {
                    return $q->where([
                        'OR' => [
                            ['Users.user_type' => 'Judge'],
                            ['Users.user_type' => 'Teacher_Parent'],
                        ],
                        'Users.is_judge' => 1,
                    ]);
                })
                ->count();
            $this->set('total_judges', $totalJudges);

            $totalPastors = $this->Conventionregistrations->find()
                ->where($registrationScope)
                ->innerJoinWith('Users', function ($q) {
                    return $q->where([
                        'Users.user_type' => 'Teacher_Parent',
                        'LOWER(TRIM(Users.title))' => 'pastor',
                    ]);
                })
                ->count();
            $this->set('total_pastors', $totalPastors);
			
            // Count registered event entries, not configured season event definitions.
            $total_conv_seas_events = $this->Crstudentevents->find()->where(["conventionseason_id"=> $convSD->id])->count();
            $this->set('total_conv_seas_events', $total_conv_seas_events);

			$total_events_judged = $this->Judgeevaluations->find()->where(["conventionseason_id" => $convSD->id])->count();
			$this->set('total_events_judged', $total_events_judged);

            $total_running_events = $this->Eventsubmissions->find()
                ->innerJoinWith('Events', function ($q) {
                    return $q->where(['Events.event_judging_type' => 'times']);
                })
                ->where(["Eventsubmissions.conventionseason_id" => $convSD->id])
                ->count();
            $this->set('total_running_events', $total_running_events);

            // Count total uploaded files across all upload columns for the selected convention season.
            $uploadCountRow = $this->Eventsubmissions->getConnection()->execute(
                "SELECT COALESCE(SUM(
                    (CASE WHEN COALESCE(NULLIF(TRIM(mediafile_file_system_name), ''), '') <> '' THEN 1 ELSE 0 END) +
                    (CASE WHEN COALESCE(NULLIF(TRIM(report), ''), '') <> '' THEN 1 ELSE 0 END) +
                    (CASE WHEN COALESCE(NULLIF(TRIM(score_sheet), ''), '') <> '' THEN 1 ELSE 0 END) +
                    (CASE WHEN COALESCE(NULLIF(TRIM(additional_documents), ''), '') <> '' THEN 1 ELSE 0 END)
                ), 0) AS uploaded_files_total
                FROM eventsubmissions
                WHERE conventionseason_id = :season_id",
                ['season_id' => (int)$convSD->id]
            )->fetch('assoc');

            $this->set('total_schools_uploads_files', (int)($uploadCountRow['uploaded_files_total'] ?? 0));
			
            $condTr = array();
            $condTr[] = "(Transactions.conventionseason_id = '".$convSD->id."')";
			
            $total_transactions = $this->Transactions->find()->where($condTr)->count();
            $this->set('total_transactions', $total_transactions);

            $hasScheduleRows = $this->Schedulingtimings->find()
                ->where(['Schedulingtimings.conventionseasons_id' => $convSD->id])
                ->count() > 0;
            $this->set('hasScheduleRows', $hasScheduleRows);
            $totalStageProgramAutomation = $this->Schedulingtimings->find()
                ->where(['Schedulingtimings.conventionseasons_id' => $convSD->id])
                ->count();
            $this->set('total_stage_program_automation', $totalStageProgramAutomation);
            $this->set('unscheduledEventsCount', $hasScheduleRows ? count($this->getCategoryOneScheduleExceptions($convSD)) : 0);
        }
        else
        {
            // `seasons` is legacy; use `conventionseasons` for active schema.
            $total_seasons = $this->Conventionseasons->find()->where(['1 = 1'])->count();
            $this->set('total_seasons', $total_seasons);
			
            $total_events = $this->Events->find()->where(['1 = 1'])->count();
            $this->set('total_events', $total_events);
			
            $total_conventions = $this->Conventions->find()->where(['1 = 1'])->count();
            $this->set('total_conventions', $total_conventions);
			
            $total_divisions = $this->Divisions->find()->where(['1 = 1'])->count();
            $this->set('total_divisions', $total_divisions);
			
            $total_schools = $this->Users->find()->where(["user_type"=> "School"])->count();
            $this->set('total_schools', $total_schools);
			
            $total_teachers_parents = $this->Users->find()->where(["user_type"=> "Teacher_Parent"])->count();
            $this->set('total_teachers_parents', $total_teachers_parents);
			
            $total_students = $this->Users->find()->where(["user_type"=> "Student"])->count();
            $this->set('total_students', $total_students);

            $this->set('total_count_summary', (int)$total_students + (int)$total_teachers_parents);

            $total_pastors = $this->Users->find()->where(["user_type"=> "Teacher_Parent", "LOWER(TRIM(title))" => 'pastor'])->count();
            $this->set('total_pastors', $total_pastors);
			
            $total_registrations = $this->Conventionregistrations->find()->where(['1 = 1'])->count();
            $this->set('total_registrations', $total_registrations);
			
            $total_transactions = $this->Transactions->find()->where(['1 = 1'])->count();
            $this->set('total_transactions', $total_transactions);
			
            $condJ = array();
            $condJ[] = "(Users.activation_status = '1' AND (Users.status = '1' OR Users.status = '2'))";
            $condJ[] = "(Users.user_type = 'Judge' OR (Users.user_type = 'Teacher_Parent' AND Users.is_judge = '1'))";
            $total_judges = $this->Users->find()->where($condJ)->count();
            $this->set('total_judges', $total_judges);

            $totalStageProgramAutomation = $this->Schedulingtimings->find()->count();
            $this->set('total_stage_program_automation', $totalStageProgramAutomation);
        }
    }

    public function permissionforms() {
        $this->set('title', ADMIN_TITLE . 'Permission Forms');
        $this->viewBuilder()->setLayout('admin');
        $this->set('dashboard', '1');
        $this->setResponse($this->getResponse()->withHeader('Cache-Control', 'private, no-store, max-age=0'));

        $seasonId = (int)$this->request->getSession()->read('sess_admin_header_season_id');
        if ($seasonId <= 0) {
            $this->Flash->error('Please select a convention season first.');
            return $this->redirect(['action' => 'dashboard']);
        }

        $season = $this->Conventionseasons->find()
            ->where(['Conventionseasons.id' => $seasonId])
            ->contain(['Conventions'])
            ->first();
        if (!$season) {
            $this->Flash->error('Selected convention season was not found.');
            return $this->redirect(['action' => 'dashboard']);
        }

        $this->set('convSD', $season);
        $this->set('permissionFormSchools', $this->permissionFormSubmissionService()->groupedForSeason($seasonId));
    }

    protected function permissionFormSubmissionService(): \App\Service\PermissionFormSubmissions {
        return new \App\Service\PermissionFormSubmissions();
    }

    public function downloadpermissionform(string $id) {
        $this->request->allowMethod(['get']);
        $this->setResponse($this->getResponse()->withHeader('Cache-Control', 'private, no-store, max-age=0'));
        $seasonId = (int)$this->request->getSession()->read('sess_admin_header_season_id');
        $service = $this->permissionFormSubmissionService();
        $submission = $service->find($id);
        if (!$submission || (int)($submission['conventionseason_id'] ?? 0) !== $seasonId) {
            throw new \Cake\Http\Exception\NotFoundException('Permission form not found.');
        }

        return $this->getResponse()
            ->withFile($service->filePath($submission), [
                'download' => $this->request->getQuery('preview') !== '1',
                'name' => (string)($submission['original_name'] ?? 'permission-form.pdf'),
            ]);
    }

    public function deletepermissionform(string $id) {
        $this->request->allowMethod(['post']);
        $this->setResponse($this->getResponse()->withHeader('Cache-Control', 'private, no-store, max-age=0'));
        if ((int)$this->request->getSession()->read('admin_id') <= 0
            || strtolower((string)$this->request->getSession()->read('admin_username')) === 'squad') {
            throw new \Cake\Http\Exception\ForbiddenException('Administrator permission to delete submissions is required.');
        }
        $seasonId = (int)$this->request->getSession()->read('sess_admin_header_season_id');
        try {
            $this->permissionFormSubmissionService()->delete($id, $seasonId);
            $this->Flash->success('Submitted PDF deleted. Its saved copy has also been removed from the school Permission Forms page.');
        } catch (\InvalidArgumentException $exception) {
            throw new \Cake\Http\Exception\NotFoundException($exception->getMessage());
        } catch (\RuntimeException $exception) {
            $this->log('Permission form deletion: ' . $exception->getMessage(), 'error');
            $this->Flash->error('The permission form could not be deleted completely. Please contact support before trying again.');
        }
        return $this->redirect(['action' => 'permissionforms']);
    }

    public function totalcount() {
        $this->set('title', ADMIN_TITLE . 'Total Count');
        $this->viewBuilder()->setLayout('admin');
        $this->set('dashboard', '1');

        $seasonId = (int)$this->request->getSession()->read('sess_admin_header_season_id');
        if ($seasonId <= 0) {
            $this->Flash->error('Please select a convention season first.');
            return $this->redirect(['action' => 'dashboard']);
        }

        $convSD = $this->Conventionseasons->find()
            ->where(['Conventionseasons.id' => $seasonId])
            ->contain(['Conventions'])
            ->first();
        if (!$convSD) {
            $this->Flash->error('Selected convention season was not found.');
            return $this->redirect(['action' => 'dashboard']);
        }
        $this->set('convSD', $convSD);

        $studentScope = [
            'Conventionregistrationstudents.convention_id' => $convSD->convention_id,
            'Conventionregistrationstudents.season_id' => $convSD->season_id,
            'Conventionregistrationstudents.season_year' => $convSD->season_year,
            'Conventionregistrationstudents.student_id IS NOT' => null,
            'Conventionregistrationstudents.student_id >' => 0,
        ];

        $maleStudents = $this->Conventionregistrationstudents->find()
            ->select(['student_id'])
            ->where($studentScope)
            ->innerJoinWith('Students', function ($q) {
                return $q->where(['Students.gender' => 'Male']);
            })
            ->distinct(['student_id'])
            ->count();
        $femaleStudents = $this->Conventionregistrationstudents->find()
            ->select(['student_id'])
            ->where($studentScope)
            ->innerJoinWith('Students', function ($q) {
                return $q->where(['Students.gender' => 'Female']);
            })
            ->distinct(['student_id'])
            ->count();
        $this->set('maleStudents', $maleStudents);
        $this->set('femaleStudents', $femaleStudents);

        $teacherScope = [
            'Conventionregistrationteachers.convention_id' => $convSD->convention_id,
            'Conventionregistrationteachers.season_id' => $convSD->season_id,
            'Conventionregistrationteachers.season_year' => $convSD->season_year,
            'Conventionregistrationteachers.teacher_id IS NOT' => null,
            'Conventionregistrationteachers.teacher_id >' => 0,
        ];

        $maleAdults = $this->Conventionregistrationteachers->find()
            ->select(['teacher_id'])
            ->where($teacherScope)
            ->innerJoinWith('Teachers', function ($q) {
                return $q->where(['Teachers.gender' => 'Male']);
            })
            ->distinct(['teacher_id'])
            ->count();
        $femaleAdults = $this->Conventionregistrationteachers->find()
            ->select(['teacher_id'])
            ->where($teacherScope)
            ->innerJoinWith('Teachers', function ($q) {
                return $q->where(['Teachers.gender' => 'Female']);
            })
            ->distinct(['teacher_id'])
            ->count();
        $this->set('maleAdults', $maleAdults);
        $this->set('femaleAdults', $femaleAdults);
    }

    public function stageprogramautomation() {
        $this->set('title', ADMIN_TITLE . 'Stage Program Automation');
        $this->viewBuilder()->setLayout('admin');
        $this->set('dashboard', '1');

        $basePath = rtrim((string)$this->request->getAttribute('base'), '/');
        $embeddedPath = ($basePath !== '' ? $basePath : '') . '/stage-program/';

        $isStageProgramDemo = Configure::read('Environment.name', 'local') === 'demo';
        $this->set('isStageProgramDemo', $isStageProgramDemo);
        if ($isStageProgramDemo) {
            $spaUrl = \App\Deployment\StageProgramDemo::url($basePath, WWW_ROOT);
        } else {
            \App\Deployment\SafetyPolicy::assertIntegrationAllowed('stage_program');
            $spaUrl = env('STAGE_PROGRAM_AUTOMATION_URL');
            if ($spaUrl === '/stage-program/' && $basePath !== '') {
                $spaUrl = $embeddedPath;
            }
            if (!$spaUrl) {
                $spaUrl = file_exists(WWW_ROOT . 'stage-program/index.html')
                    ? $embeddedPath
                    : 'http://127.0.0.1:3000';
            }
        }

        $this->set('spaUrl', $spaUrl);
    }

    public function askstatistics() {
        $this->request->allowMethod(['post']);
        $session = $this->request->getSession();
        $response = $this->getResponse()->withType('json')
            ->withHeader('Cache-Control', 'private, no-store');
        if (!(int)$session->read('admin_id') || strtolower((string)$session->read('admin_username')) === 'squad') {
            throw new \Cake\Http\Exception\ForbiddenException('Administrator statistics access is required.');
        }
        $seasonId = (int)$session->read('sess_admin_header_season_id');
        if ($seasonId <= 0 || !$this->Conventionseasons->exists(['id' => $seasonId])) {
            return $response->withStatus(400)->withStringBody(json_encode([
                'error' => 'Select a convention season in the header before asking a question.',
            ], JSON_THROW_ON_ERROR));
        }
        $question = $this->request->getData('question');
        try {
            if (!is_string($question)) {
                throw new \DomainException('Enter a statistics question.');
            }
            \App\Service\DashboardAssistant::safeQuestion($question);
            if (time() - (int)$session->read('statistics_last_request') < 5) {
                return $response->withStatus(429)->withHeader('Retry-After', '5')->withStringBody(json_encode([
                    'error' => 'Please wait five seconds between questions.',
                ], JSON_THROW_ON_ERROR));
            }
            $session->write('statistics_last_request', time());
            $assistant = new \App\Service\DashboardAssistant(
                new \Cake\Http\Client(),
                (string)Configure::read('Groq.apiKey', ''),
            );
            $plan = $assistant->plan($question);
            $topic = $plan['topic'];
            $answer = (new \App\Service\ConventionStatistics($this->Conventionseasons->getConnection()))
                ->answer($seasonId, $plan);
            $slug = $this->Conventionseasons->find()->select(['slug'])->where(['id' => $seasonId])->first()->slug;
            $answer['reportUrl'] = \Cake\Routing\Router::url(match ($topic) {
                'payments' => ['prefix' => 'Admin', 'controller' => 'Transactions', 'action' => 'index'],
                'evaluations' => ['prefix' => 'Admin', 'controller' => 'Judgeevaluations', 'action' => 'index'],
                'schedules' => ['prefix' => 'Admin', 'controller' => 'Schedulingreports', 'action' => 'byrooms', $slug],
                'results' => ['prefix' => 'Admin', 'controller' => 'Results', 'action' => 'overallpositions', $slug],
                default => ['prefix' => 'Admin', 'controller' => 'Admins', 'action' => 'totalcount'],
            });
            return $response->withStringBody(json_encode($answer, JSON_THROW_ON_ERROR));
        } catch (\DomainException $error) {
            return $response->withStatus(422)->withStringBody(json_encode(['error' => $error->getMessage()], JSON_THROW_ON_ERROR));
        } catch (\Cake\Http\Exception\ServiceUnavailableException $error) {
            return $response->withStatus(503)->withStringBody(json_encode([
                'error' => 'AI reporting is disabled by the environment integration policy. Enable groq in the protected server configuration.',
            ], JSON_THROW_ON_ERROR));
        } catch (\RuntimeException $error) {
            $this->log('Dashboard assistant failed: ' . get_class($error) . ' (code ' . (int)$error->getCode() . ').', 'error');
            return $response->withStatus(503)->withStringBody(json_encode([
                'error' => 'Statistics could not be retrieved. Check the Groq key, provider limits and server connection, then try again.',
            ], JSON_THROW_ON_ERROR));
        }
    }

    public function liveschedule() {
        $this->set('title', ADMIN_TITLE . 'Live Schedule');
        $this->viewBuilder()->setLayout('admin');
        $this->set('dashboard', '1');
        $this->set('refreshSeconds', 5);
        $this->set('feedUrl', $this->request->getAttribute('base') . '/admin/admins/liveschedulefeed');
    }

    public function liveschedulefeed() {
        $this->request->allowMethod(['get']);
        $seasonId = (int)$this->request->getSession()->read('sess_admin_header_season_id');
        if ($seasonId <= 0) {
            return $this->liveScheduleJson(400, ['error' => 'Please select a convention season first.']);
        }

        $season = $this->Conventionseasons->find()
            ->where(['Conventionseasons.id' => $seasonId])
            ->select(['id', 'convention_id', 'season_id', 'season_year'])
            ->first();
        if (!$season) {
            return $this->liveScheduleJson(404, ['error' => 'Selected convention season was not found.']);
        }

        $seasonScope = [
            'Conventionseasonroomevents.conventionseasons_id' => $seasonId,
            'Conventionseasonroomevents.convention_id' => $season->convention_id,
            'Conventionseasonroomevents.season_id' => $season->season_id,
            'Conventionseasonroomevents.season_year' => $season->season_year,
        ];
        $roomRecords = $this->fetchTable('Conventionseasonroomevents')->find()
            ->where($seasonScope)
            ->contain(['Conventionrooms' => function ($query) {
                return $query->select(['id', 'room_name']);
            }])
            ->all();
        $roomNames = [];
        foreach ($roomRecords as $roomRecord) {
            $roomId = (int)$roomRecord->room_id;
            if ($roomId > 0 && !isset($roomNames[$roomId])) {
                $roomNames[$roomId] = (string)($roomRecord->Conventionrooms->room_name ?? ('Room ' . $roomId));
            }
        }

        $now = new \DateTimeImmutable('now');
        $fromDate = $now->modify('-1 day')->format('Y-m-d');
        $timingsQuery = $this->Schedulingtimings->find();
        $timings = $timingsQuery->select([
                'id', 'room_id', 'event_id', 'schedule_category', 'match_number', 'round_number',
                'sch_date_time', 'start_time', 'finish_time', 'group_name', 'group_name_opponent',
                'user_id', 'user_type', 'user_id_opponent', 'is_bye', 'conventionregistration_id',
                'winner_key' => 'MatchResult.winner_key',
                'result_recorded_at' => 'MatchResult.modified',
                'winner_first_name' => 'MatchWinner.first_name',
                'winner_last_name' => 'MatchWinner.last_name',
                'winner_group_name' => $timingsQuery->expr(
                    "CASE WHEN SUBSTRING_INDEX(MatchResult.winner_key, ':', -1) = '1'
                     THEN WinnerSlot.group_name ELSE WinnerSlot.group_name_opponent END"
                ),
            ])
            ->leftJoin(['MatchResult' => 'knockout_match_results'], [
                'MatchResult.schedulingtiming_id = Schedulingtimings.id',
            ])
            ->leftJoin(['WinnerSlot' => 'schedulingtimings'], [
                "WinnerSlot.id = CAST(SUBSTRING_INDEX(MatchResult.winner_key, ':', 1) AS UNSIGNED)",
                'WinnerSlot.event_id = Schedulingtimings.event_id',
                'WinnerSlot.conventionseasons_id = Schedulingtimings.conventionseasons_id',
            ])
            ->leftJoin(['MatchWinner' => 'users'], [
                "MatchWinner.id = CASE WHEN SUBSTRING_INDEX(MatchResult.winner_key, ':', -1) = '1'
                 THEN WinnerSlot.user_id ELSE WinnerSlot.user_id_opponent END",
            ])
            ->where([
                'Schedulingtimings.conventionseasons_id' => $seasonId,
                'OR' => [
                    'Schedulingtimings.sch_date_time >=' => $fromDate,
                    'MatchResult.modified >=' => $now->format('Y-m-d'),
                ],
                'Schedulingtimings.sch_date_time IS NOT' => null,
                'Schedulingtimings.start_time IS NOT' => null,
                'Schedulingtimings.finish_time IS NOT' => null,
            ])
            ->contain([
                'Events' => function ($query) {
                    return $query->select(['id', 'event_id_number', 'event_name']);
                },
                'Users' => function ($query) {
                    return $query->select(['id', 'first_name', 'last_name']);
                },
                'Opponentuser' => function ($query) {
                    return $query->select(['id', 'first_name', 'last_name']);
                },
                'Conventionrooms' => function ($query) {
                    return $query->select(['id', 'room_name']);
                },
            ])
            ->orderBy([
                'Schedulingtimings.sch_date_time' => 'ASC',
                'Schedulingtimings.start_time' => 'ASC',
                'Schedulingtimings.id' => 'ASC',
            ])
            ->all();

        [$evaluatedStudents, $evaluatedGroups] = $this->liveScheduleEvaluations($seasonId);
        $today = $now->format('Y-m-d');
        $panels = [];
        $recentCompleted = [];
        foreach ($timings as $timing) {
            $roomId = (int)$timing->room_id;
            if ($roomId <= 0) {
                continue;
            }
            if (!isset($roomNames[$roomId])) {
                $roomNames[$roomId] = (string)($timing->Conventionrooms?->room_name ?? ('Room ' . $roomId));
            }
            $date = $timing->sch_date_time instanceof \DateTimeInterface
                ? $timing->sch_date_time->format('Y-m-d')
                : substr((string)$timing->sch_date_time, 0, 10);
            $startTime = $timing->start_time instanceof \DateTimeInterface
                ? $timing->start_time->format('H:i:s')
                : (string)$timing->start_time;
            $finishTime = $timing->finish_time instanceof \DateTimeInterface
                ? $timing->finish_time->format('H:i:s')
                : (string)$timing->finish_time;
            $startAt = new \DateTimeImmutable($date . ' ' . $startTime);
            $finishAt = new \DateTimeImmutable($date . ' ' . $finishTime);
            $eventId = (int)$timing->event_id;
            $isComplete = match ((int)$timing->schedule_category) {
                1 => isset($evaluatedGroups[$eventId][(int)$timing->conventionregistration_id][$this->liveScheduleGroupName($timing->group_name)]),
                4 => $timing->user_type === 'Student' && isset($evaluatedStudents[$eventId][(int)$timing->user_id]),
                2, 3 => !empty($timing->winner_key),
                default => false,
            };
            $resultRecordedAt = (string)$timing->result_recorded_at;
            $resultRecordedToday = $isComplete && substr($resultRecordedAt, 0, 10) === $today;
            $hasFinished = $finishAt < $now;
            if ($hasFinished && (!$isComplete || ($date !== $today && !$resultRecordedToday))) {
                continue;
            }
            $entry = [
                'id' => (int)$timing->id,
                'isComplete' => $isComplete,
                'isCurrent' => !$isComplete && $startAt <= $now && !$hasFinished,
                'timeRange' => $startAt->format('D j M, h:i A') . ' - ' . $finishAt->format('h:i A'),
                'event' => trim((string)($timing->Events?->event_name ?? 'Event')) . ' (' . trim((string)($timing->Events?->event_id_number ?? 'N/A')) . ')',
                'match' => $this->liveScheduleMatchLabel($timing),
            ];
            if ($isComplete && !empty($timing->winner_key)) {
                $winnerParts = array_map(static fn ($part) => trim((string)$part), [
                    $timing->winner_first_name, $timing->winner_last_name, $timing->winner_group_name,
                ]);
                $entry['winner'] = implode(' ', array_filter($winnerParts, static fn ($part) => $part !== ''));
            }
            if ($hasFinished || $resultRecordedToday) {
                $completedAt = $resultRecordedToday ? $resultRecordedAt : $finishAt->format('Y-m-d H:i:s');
                if (!isset($recentCompleted[$roomId]) || $completedAt >= $recentCompleted[$roomId]['completedAt']) {
                    $recentCompleted[$roomId] = ['entry' => $entry, 'completedAt' => $completedAt];
                }
            }
            if (!$hasFinished && count($panels[$roomId] ?? []) < 6) {
                $panels[$roomId][] = $entry;
            }
        }

        ksort($roomNames);
        $rooms = [];
        foreach ($roomNames as $roomId => $roomName) {
            $entries = $panels[$roomId] ?? [];
            if (isset($recentCompleted[$roomId])) {
                $completed = $recentCompleted[$roomId]['entry'];
                if (!in_array($completed['id'], array_column($entries, 'id'), true)) {
                    array_unshift($entries, $completed);
                    $entries = array_slice($entries, 0, 6);
                }
            }
            $rooms[] = [
                'roomId' => $roomId,
                'roomName' => $roomName,
                'entries' => $entries,
            ];
        }

        return $this->liveScheduleJson(200, [
            'season' => 'Season ' . (int)$season->season_year,
            'generatedAt' => $now->format(\DateTimeInterface::ATOM),
            'rooms' => $rooms,
        ]);
    }

    private function liveScheduleEvaluations(int $seasonId): array {
        $evaluations = $this->Judgeevaluations->find()
            ->select([
                'event_id' => 'Eventsubmissions.event_id',
                'registration_id' => 'Eventsubmissions.conventionregistration_id',
                'student_id' => 'Eventsubmissions.student_id',
                'group_name' => 'Eventsubmissions.group_name',
            ])
            ->innerJoinWith('Eventsubmissions')
            ->where([
                'Judgeevaluations.conventionseason_id' => $seasonId,
                'Eventsubmissions.conventionseason_id' => $seasonId,
                'Judgeevaluations.total_marks_obtained IS NOT' => null,
                'COALESCE(Judgeevaluations.did_not_attend, 0) = 0',
                'COALESCE(Judgeevaluations.withdraw_yes_no, 0) = 0',
            ])
            ->distinct()
            ->enableHydration(false)
            ->all();

        $students = [];
        $groups = [];
        foreach ($evaluations as $evaluation) {
            $eventId = (int)$evaluation['event_id'];
            $studentId = (int)$evaluation['student_id'];
            if ($studentId > 0) {
                $students[$eventId][$studentId] = true;
            } else {
                $groups[$eventId][(int)$evaluation['registration_id']][$this->liveScheduleGroupName($evaluation['group_name'])] = true;
            }
        }

        if ($groups) {
            $connection = $this->Judgeevaluations->getConnection();
            if ((new \App\Service\CombinedTeams($connection))->available()) {
                $teams = $connection->execute(
                    'SELECT event_id, group_name, source_registration_id, partner_registration_id
                     FROM combined_teams WHERE conventionseason_id = ? AND status = 1',
                    [$seasonId]
                )->fetchAll('assoc');
                foreach ($teams as $team) {
                    $eventId = (int)$team['event_id'];
                    $groupName = $this->liveScheduleGroupName($team['group_name']);
                    $sourceId = (int)$team['source_registration_id'];
                    $partnerId = (int)$team['partner_registration_id'];
                    if (isset($groups[$eventId][$sourceId][$groupName]) || isset($groups[$eventId][$partnerId][$groupName])) {
                        $groups[$eventId][$sourceId][$groupName] = true;
                        $groups[$eventId][$partnerId][$groupName] = true;
                    }
                }
            }
        }

        return [$students, $groups];
    }

    private function liveScheduleGroupName(?string $name): string {
        $name = mb_strtolower(trim((string)$name));
        return $name === 'ungrouped' ? '' : $name;
    }

    private function liveScheduleMatchLabel(object $timing): string {
        $category = (int)($timing->schedule_category ?? 0);
        if ($category === 1) {
            $groupName = trim((string)($timing->group_name ?? ''));
            return $groupName !== '' ? ('Group ' . $groupName) : 'Open Performance';
        }
        if ($category === 2 || $category === 3) {
            $left = trim((string)($timing->Users?->first_name ?? ''));
            $right = trim((string)($timing->Opponentuser?->first_name ?? ''));
            $prefix = 'Round ' . (int)($timing->round_number ?? 0) . ' Match ' . (int)($timing->match_number ?? 0);
            if ((int)($timing->is_bye ?? 0) === 1) {
                return $prefix . ': ' . $left . ' (BYE)';
            }
            if ($left !== '' && $right !== '') {
                return $prefix . ': ' . $left . ' vs ' . $right;
            }
            return $prefix;
        }
        $name = trim((string)($timing->Users?->first_name ?? ''));
        return $name !== '' ? $name : 'Scheduled item';
    }

    private function liveScheduleJson(int $status, array $payload) {
        return $this->getResponse()
            ->withStatus($status)
            ->withType('application/json')
            ->withHeader('Cache-Control', 'private, no-store')
            ->withStringBody(json_encode($payload, JSON_THROW_ON_ERROR));
    }

    public function unscheduledevents() {
        $this->set('title', ADMIN_TITLE . 'Unscheduled Events');
        $this->viewBuilder()->setLayout('admin');
        $this->set('dashboard', '1');

        $seasonId = (int)$this->request->getSession()->read('sess_admin_header_season_id');
        if ($seasonId <= 0) {
            $this->Flash->error('Please select a convention season first.');
            return $this->redirect(['action' => 'dashboard']);
        }

        $convSD = $this->Conventionseasons->find()
            ->where(['Conventionseasons.id' => $seasonId])
            ->contain(['Conventions'])
            ->first();
        if (!$convSD) {
            $this->Flash->error('Selected convention season was not found.');
            return $this->redirect(['action' => 'dashboard']);
        }

        $this->set('convSD', $convSD);
        $scheduleExceptionItems = $this->getCategoryOneScheduleExceptions($convSD);
        $this->set('scheduleExceptionItems', $scheduleExceptionItems);
        $this->set('schedulingWarnings', $this->getLatestSchedulingWarnings($convSD, $scheduleExceptionItems));
    }

    private function getLatestSchedulingWarnings($convSD, array $scheduleExceptionItems): array {
        $warnings = [];
        $categoryOne = (array)$this->request->getSession()->read('Scheduling.runWarnings.category1');
        $ungrouped = (int)($categoryOne['ungrouped'] ?? 0);
        $skipped = (int)($categoryOne['skipped'] ?? 0);
        if (!empty($categoryOne['entries'])) {
            $warnings[] = 'Category 1 entries that need correcting by the school or admin: '.implode('; ', (array)$categoryOne['entries']).'.';
            $ungrouped = 0;
            $skipped = 0;
        } elseif ($ungrouped === 0 && $skipped === 0) {
            $ungrouped = count(array_filter($scheduleExceptionItems, function ($item) {
                return strpos((string)$item['reason'], 'Students not grouped') !== false;
            }));
            $skipped = count($scheduleExceptionItems);
        }
        if ($ungrouped > 0) {
            $warnings[] = 'Category 1 used Ungrouped fallback for '.$ungrouped.' registration/event entry(ies) where group name was missing.';
        }
        if ($skipped > 0) {
            $warnings[] = 'Category 1 skipped '.$skipped.' registration/event group entry(ies) because no matching event submission was found.';
        }

        $latestSchedule = $this->Schedulings->find()
            ->where(['Schedulings.conventionseasons_id' => $convSD->id])
            ->order(['Schedulings.modified' => 'DESC', 'Schedulings.id' => 'DESC'])
            ->first();
        if (!$latestSchedule || empty($latestSchedule->start_date)) {
            return $warnings;
        }

        $startDate = date('Y-m-d', strtotime((string)$latestSchedule->start_date));
        $numberOfDays = max(1, (int)($latestSchedule->number_of_days ?? 1));
        $endDate = date('Y-m-d', strtotime($startDate.' +'.($numberOfDays - 1).' day'));
        $categoryTwoWarnings = (array)$this->request->getSession()->read('Scheduling.runWarnings.category2');
        foreach ($categoryTwoWarnings as $eventNumber => $eventWarning) {
            $fallback = (int)($eventWarning['fallback'] ?? 0);
            $overflow = (int)($eventWarning['overflow'] ?? 0);
            if ($fallback > 0) {
                $warnings[] = 'Category 2 fallback placed '.$fallback.' remaining match(es) for event '.$eventNumber.'.';
            }
            if ($overflow > 0) {
                $warnings[] = 'Category 2 overflow placed '.$overflow.' remaining match(es) for event '.$eventNumber.' on days after the configured window.';
            }
        }

        $overflowCount = $this->Schedulingtimings->find()
            ->where([
                'Schedulingtimings.conventionseasons_id' => $convSD->id,
                'Schedulingtimings.schedule_category' => 2,
                'Schedulingtimings.sch_date_time >' => $endDate.' 23:59:59',
            ])
            ->count();
        if ($overflowCount > 0) {
            $warnings[] = 'Scheduling reached the configured convention window from '.date('D j M Y', strtotime($startDate)).' to '.date('D j M Y', strtotime($endDate)).'. Some items could not be placed inside the selected Number of Days.';
        }

        return array_values(array_unique($warnings));
    }

    private function getCategoryOneScheduleExceptions($convSD): array {
        $conventionRegistrations = $this->Conventionregistrations->find()
            ->select(['id', 'user_id'])
            ->where(['Conventionregistrations.conventionseason_id' => $convSD->id])
            ->all();
        $registrationSchoolIds = [];
        foreach ($conventionRegistrations as $conventionRegistration) {
            $registrationSchoolIds[(int)$conventionRegistration->id] = (int)$conventionRegistration->user_id;
        }

        $schoolNames = [];
        $schoolIds = array_values(array_unique(array_filter($registrationSchoolIds)));
        if (count($schoolIds) > 0) {
            $schools = $this->Users->find()->select(['id', 'first_name'])->where(['Users.id IN' => $schoolIds])->all();
            foreach ($schools as $school) {
                $schoolNames[(int)$school->id] = (string)$school->first_name;
            }
        }

        $categoryOneEvents = $this->Events->find()
            ->select(['id', 'event_id_number', 'event_name'])
            ->where([
                'Events.needs_schedule' => '1',
                'Events.group_event_yes_no' => '1',
                'Events.event_kind_id' => 'Sequential',
                'Events.has_to_be_consecutive' => '1',
            ])
            ->all();
        $eventDetails = [];
        foreach ($categoryOneEvents as $event) {
            $eventDetails[(int)$event->id] = $event;
        }
        if (count($eventDetails) === 0) {
            return [];
        }

        $registrationEvents = $this->Crstudentevents->find()
            ->select(['conventionregistration_id', 'event_id', 'group_name', 'student_id'])
            ->where([
                'Crstudentevents.conventionseason_id' => $convSD->id,
                'Crstudentevents.convention_id' => $convSD->convention_id,
                'Crstudentevents.event_id IN' => array_keys($eventDetails),
            ])
            ->all();
        $studentIds = [];
        foreach ($registrationEvents as $registrationEvent) {
            if ((int)$registrationEvent->student_id > 0) {
                $studentIds[] = (int)$registrationEvent->student_id;
            }
        }
        $studentNames = [];
        if (count($studentIds) > 0) {
            $students = $this->Users->find()
                ->select(['id', 'first_name', 'last_name'])
                ->where(['Users.id IN' => array_values(array_unique($studentIds))])
                ->all();
            foreach ($students as $student) {
                $studentNames[(int)$student->id] = trim((string)($student->first_name . ' ' . $student->last_name));
            }
        }

        $exceptions = [];
        $exceptionIndexes = [];
        foreach ($registrationEvents as $registrationEvent) {
            $registrationId = (int)$registrationEvent->conventionregistration_id;
            $eventId = (int)$registrationEvent->event_id;
            $schoolId = $registrationSchoolIds[$registrationId] ?? 0;
            $event = $eventDetails[$eventId] ?? null;
            if ($schoolId <= 0 || !$event) {
                continue;
            }

            $groupName = trim((string)$registrationEvent->group_name);
            $exceptionKey = $registrationId . '|' . $eventId . '|' . ($groupName === '' ? 'Ungrouped' : $groupName);
            $studentName = $studentNames[(int)$registrationEvent->student_id] ?? '';

            $submissionConditions = [
                'Eventsubmissions.conventionregistration_id' => $registrationId,
                'Eventsubmissions.conventionseason_id' => $convSD->id,
                'Eventsubmissions.convention_id' => $convSD->convention_id,
                'Eventsubmissions.season_id' => $convSD->season_id,
                'Eventsubmissions.season_year' => $convSD->season_year,
                'Eventsubmissions.event_id' => $eventId,
                'Eventsubmissions.user_id' => $schoolId,
            ];
            if ($groupName === '') {
                $submissionConditions[] = "(Eventsubmissions.group_name = 'Ungrouped' OR Eventsubmissions.group_name IS NULL OR TRIM(Eventsubmissions.group_name) = '')";
            } else {
                $submissionConditions['Eventsubmissions.group_name'] = $groupName;
            }

            $hasMatchingSubmission = $this->Eventsubmissions->find()->where($submissionConditions)->count() > 0;
            if ($groupName === '' || !$hasMatchingSubmission) {
                if (isset($exceptionIndexes[$exceptionKey])) {
                    if ($studentName !== '' && !in_array($studentName, $exceptions[$exceptionIndexes[$exceptionKey]]['students'], true)) {
                        $exceptions[$exceptionIndexes[$exceptionKey]]['students'][] = $studentName;
                    }
                    continue;
                }

                $reasons = [];
                if ($groupName === '') {
                    $reasons[] = 'Students not grouped';
                }
                if (!$hasMatchingSubmission) {
                    $reasons[] = 'Missing matching upload';
                }
                $exceptions[] = [
                    'school' => $schoolNames[$schoolId] ?? 'Unassigned school',
                    'event' => trim((string)($event->event_id_number . ' ' . $event->event_name)),
                    'participant' => $groupName !== '' ? 'Group ' . $groupName : 'Not grouped',
                    'reason' => implode('; ', $reasons),
                    'students' => $studentName !== '' ? [$studentName] : [],
                ];
                $exceptionIndexes[$exceptionKey] = count($exceptions) - 1;
            }
        }

        usort($exceptions, function ($left, $right) {
            return [$left['school'], $left['event'], $left['participant']] <=> [$right['school'], $right['event'], $right['participant']];
        });
        return $exceptions;
    }

    private function isDeveloperAdmin(): bool {
        $adminId = $this->request->getSession()->read('admin_id');
        if (!$adminId) {
            return false;
        }
        return $this->Admins->find()->where([
            'Admins.id' => $adminId,
            'Admins.username' => 'Developer',
            'Admins.status' => 1,
        ])->count() === 1;
    }

    public function errorlogs() {
        $this->request->allowMethod(['get']);
        if (!$this->isDeveloperAdmin()) {
            throw new \Cake\Http\Exception\ForbiddenException('Error logs are available only to the Developer account.');
        }
        $this->viewBuilder()->setLayout('admin');
        $this->set('title', ADMIN_TITLE . 'Error Logs');
        $this->setResponse($this->getResponse()->withHeader('Cache-Control', 'no-store'));
        $reader = new \App\Utility\PortalErrorLogs();
        $files = [];
        $result = ['rows' => [], 'total' => 0, 'page' => 1, 'pages' => 1];
        $selectedFile = '';
        $search = $this->request->getQuery('search', '');
        $file = $this->request->getQuery('file', '');
        $page = $this->request->getQuery('page', '1');
        if (!is_string($search) || !is_string($file) || !is_string($page) || !ctype_digit($page) || strlen($search) > 200) {
            throw new \Cake\Http\Exception\BadRequestException('Invalid log search or page.');
        }
        try {
            $files = $reader->files();
            $selectedFile = $file !== '' ? $file : ($files[0] ?? '');
            if ($selectedFile !== '') {
                $result = $reader->read($selectedFile, $search, (int)$page);
            }
        } catch (\InvalidArgumentException $exception) {
            throw new \Cake\Http\Exception\BadRequestException($exception->getMessage());
        } catch (\RuntimeException $exception) {
            \Cake\Log\Log::error('Developer error log viewer: ' . $exception->getMessage());
            $this->Flash->error($exception->getMessage());
        }
        $this->set(compact('files', 'selectedFile', 'search', 'result'));
    }

    public function deleteerrorlogs() {
        $this->request->allowMethod(['post']);
        if (!$this->isDeveloperAdmin()) {
            throw new \Cake\Http\Exception\ForbiddenException('Error logs are available only to the Developer account.');
        }
        try {
            $count = (new \App\Utility\PortalErrorLogs())->clearAll();
            $this->Flash->success('Deleted all recorded entries from ' . $count . ' portal error log file(s).');
        } catch (\RuntimeException $exception) {
            \Cake\Log\Log::error('Developer error log deletion: ' . $exception->getMessage());
            $this->Flash->error('Could not clear all error logs. Some files may already have been cleared. ' . $exception->getMessage());
        }
        return $this->redirect(['action' => 'errorlogs']);
    }

    public function squad247() {
        $this->set('title', ADMIN_TITLE . '24/7 Squad Information');
        $this->viewBuilder()->setLayout('admin');
        $this->set('dashboard', '1');

        $contentFile = CONFIG . 'squad247_content.json';
        $defaultData = [
            'convention_subtitle' => 'Regional Student Conventions 2025',
            'convention_dates_message' => '',
            'convention_dates_message_enabled' => false,
            'application_intro' => 'Southern Cross Educational Enterprises is seeking applications from A.C.E. Graduates and supporters to join the 2025 Regional Convention 24/7 Squads in the following regions:',
            'success_requirements' => [
                'Be at least 17 years of age (if under 18 and staying on site, events team will contact parent/guardian).',
                'Will not be eligible to compete as a student at the Convention.',
                'Will not have responsibility as a sponsor or accompanist for children or students attending Convention.',
                'Will be willing to volunteer their time 24/7 during Convention in any area (judging, stage handling, sound/audio, general help).',
                'Be able to arrive prior to check-in and remain until after awards and campsite clean-up.',
                'Be flexible in sleeping arrangements.',
                'Be passionate about the purpose and ministry of Student Conventions.',
            ],
            'successful_need_to' => [
                'Cover their own transport expenses and registration fee listed on the application form.',
                'Registration fee for PNG, Fiji, Cook Islands, Solomon Islands and AUS workshop includes convention registration, food, 24/7 pin and 24/7 T-shirt.',
                'Registration fee for Indonesia and NZ includes convention registration, onsite accommodation and food, and 24/7 T-shirt.',
                'If travelling internationally, check with Events Coordinator for extra food, accommodation and transport cost estimates.',
                'Be prepared to use any musical or platform gifts at evening rallies.',
            ],
            'important_note' => 'Regional Squad experience is required (where possible) for South Pacific Squad applicants.',
            'applications_email' => 'events@scee.edu.au',
            'applications_deadline' => 'ALL APPLICATIONS MUST BE RECEIVED TWO MONTHS PRIOR to the commencement of the Convention.',
            'page2_title' => '24/7 Squad Regional Application Form 2025 (Page 2)',
            'page2_description' => 'The application form includes personal details, country selection, convention experience, references, testimony, and declaration sections.',
            'applicant_must_provide' => [
                'A current portrait photo.',
                'A reference from Principal and/or Pastor.',
                'Personal testimony of salvation and current walk with the Lord.',
                'A description of church background and beliefs.',
            ],
            'blue_card_requirement' => 'For Australian/NZ conventions, Australian volunteers at Australian conventions must hold an approved Blue Card (or the relevant state Working With Children approval). Applicants can apply via bluecard.qld.gov.au.',
            'payment_options' => 'Once the application is received, specific payment details are sent based on the country selected.',
            'regions_left' => [
                ['name' => 'FIJI', 'dates' => '30 June - 4 July'],
                ['name' => 'NZ', 'dates' => '1 - 5 September'],
            ],
            'regions_right' => [
                ['name' => 'PNG', 'dates' => '8 - 12 September'],
                ['name' => 'AUS Workshop', 'dates' => '10 - 12 June'],
                ['name' => 'INDO', 'dates' => '13 - 17 October'],
            ],
            'fees' => [
                ['name' => 'Fiji', 'amount' => '100 FJD'],
                ['name' => 'AUS', 'amount' => '100 AUD'],
                ['name' => 'NZ', 'amount' => '200 NZD'],
                ['name' => 'PNG', 'amount' => '225 Kina'],
                ['name' => 'INDO', 'amount' => '1,500,000 Rp'],
            ],
        ];

        $squad247Data = $defaultData;
        if (is_file($contentFile)) {
            $decoded = json_decode((string)@file_get_contents($contentFile), true);
            if (is_array($decoded)) {
                if (isset($decoded['convention_subtitle'])) {
                    $squad247Data['convention_subtitle'] = trim((string)$decoded['convention_subtitle']);
                }
                foreach (['convention_dates_message','application_intro','important_note','applications_email','applications_deadline','page2_title','page2_description','blue_card_requirement','payment_options'] as $textKey) {
                    if (isset($decoded[$textKey])) {
                        $squad247Data[$textKey] = trim((string)$decoded[$textKey]);
                    }
                }
                $squad247Data['convention_dates_message_enabled'] = array_key_exists('convention_dates_message_enabled', $decoded)
                    ? filter_var($decoded['convention_dates_message_enabled'], FILTER_VALIDATE_BOOLEAN)
                    : $squad247Data['convention_dates_message'] !== '';
                foreach (['success_requirements','successful_need_to','applicant_must_provide'] as $listKey) {
                    if (isset($decoded[$listKey]) && is_array($decoded[$listKey])) {
                        $squad247Data[$listKey] = $decoded[$listKey];
                    }
                }
                if (isset($decoded['regions_left']) && is_array($decoded['regions_left'])) {
                    $squad247Data['regions_left'] = $decoded['regions_left'];
                }
                if (isset($decoded['regions_right']) && is_array($decoded['regions_right'])) {
                    $squad247Data['regions_right'] = $decoded['regions_right'];
                }
                if (isset($decoded['fees']) && is_array($decoded['fees'])) {
                    $squad247Data['fees'] = $decoded['fees'];
                }
            }
        }

        if ($this->request->is('post')) {
            $formMode = trim((string)$this->request->getData('s247_mode'));
            if ($formMode === 'manual_add') {
                $manual = (array)$this->request->getData('Manual247', []);

                $toText = static function ($value) {
                    return trim((string)$value);
                };

                $fullName = $toText($manual['full_name'] ?? '');
                $age = $toText($manual['age'] ?? '');
                $gender = $toText($manual['gender'] ?? '');
                $country = $toText($manual['country'] ?? '');
                $phone = $toText($manual['phone'] ?? '');
                $email = $toText($manual['email'] ?? '');
                $schoolHssp = $toText($manual['school_hssp'] ?? '');

                $conventions = isset($manual['conventions']) && is_array($manual['conventions']) ? $manual['conventions'] : [];
                $conventions = array_values(array_filter(array_map(function ($item) use ($toText) {
                    return $toText($item);
                }, $conventions), function ($item) {
                    return $item !== '';
                }));
                $conventionsText = implode(', ', $conventions);

                $reasonsToAttend = $toText($manual['reasons_to_attend'] ?? '');
                $conventionExperience = $toText($manual['convention_experience'] ?? '');

                $hasBlueCard = !empty($manual['has_blue_card']);
                $blueCardNumber = $toText($manual['blue_card_number'] ?? '');
                $blueCardExpiryDate = $toText($manual['blue_card_expiry_date'] ?? '');
                $blueCardApplicationProvided = $toText($manual['blue_card_application_provided'] ?? '');

                $serviceHistory = $toText($manual['service_history'] ?? 'new');
                $servedYear = $toText($manual['served_year'] ?? '');
                $currentTestimony = $toText($manual['current_testimony'] ?? '');
                $salvationTestimony = $toText($manual['salvation_testimony'] ?? '');
                $churchBackground = $toText($manual['church_background'] ?? '');
                $portraitPhotoProvided = $toText($manual['portrait_photo_provided'] ?? '');
                $principalPastorReferenceProvided = $toText($manual['principal_pastor_reference_provided'] ?? '');

                $hasDietaryRequirements = !empty($manual['has_dietary_requirements']);
                $dietaryRequirements = $toText($manual['dietary_requirements'] ?? '');

                $applicantSignatureName = $toText($manual['applicant_signature_name'] ?? '');
                $applicantSignatureDate = $toText($manual['applicant_signature_date'] ?? '');
                $parentGuardianName = $toText($manual['parent_guardian_name'] ?? '');
                $parentGuardianConfirmation = $toText($manual['parent_guardian_confirmation'] ?? '');
                $parentGuardianDate = $toText($manual['parent_guardian_date'] ?? '');

                $position = $toText($manual['position'] ?? '');
                $notes = $toText($manual['notes'] ?? '');
                $submittedAt = trim((string)($manual['submitted_at'] ?? ''));

                if ($fullName === '' || empty($conventions)) {
                    $this->Flash->error('Please provide at least Full Name and one Convention selection for manual entry.');
                } else {
                    $rawFields = [
                        ['label' => 'Full Name', 'value' => $fullName],
                        ['label' => 'Age', 'value' => $age],
                        ['label' => 'Gender', 'value' => $gender],
                        ['label' => 'Country', 'value' => $country],
                        ['label' => 'Phone', 'value' => $phone],
                        ['label' => 'Email', 'value' => $email],
                        ['label' => 'A.C.E. School / HSSP you attend(ed) as a student', 'value' => $schoolHssp],
                        ['label' => 'Convention(s) Applying For', 'value' => $conventionsText],
                        ['label' => 'Please state your reasons for wanting to attend', 'value' => $reasonsToAttend],
                        ['label' => 'Convention experience and items you are willing to perform', 'value' => $conventionExperience],
                        ['label' => 'I have a current Blue Card', 'value' => $hasBlueCard ? 'Yes' : 'No'],
                        ['label' => 'Blue Card Number', 'value' => $blueCardNumber],
                        ['label' => 'Blue Card Expiry Date', 'value' => $blueCardExpiryDate],
                        ['label' => 'Blue Card application form provided', 'value' => $blueCardApplicationProvided],
                        ['label' => 'Squad Service History', 'value' => $serviceHistory === 'served' ? 'I have served as a 24/7 Squad Member before' : 'I have not previously served as a 24/7 Squad Member'],
                        ['label' => 'If you have served before, what year?', 'value' => $servedYear],
                        ['label' => 'A current portrait photo of yourself provided', 'value' => $portraitPhotoProvided],
                        ['label' => 'A reference from your Principal and/or Pastor provided', 'value' => $principalPastorReferenceProvided],
                        ['label' => 'Your personal testimony of salvation', 'value' => $salvationTestimony],
                        ['label' => 'A description of your church background and beliefs', 'value' => $churchBackground],
                        ['label' => 'A current testimony of your walk with the Lord', 'value' => $currentTestimony],
                        ['label' => 'I have special dietary requirements or allergies', 'value' => $hasDietaryRequirements ? 'Yes' : 'No'],
                        ['label' => 'Please state your requirements', 'value' => $dietaryRequirements],
                        ['label' => "Applicant's Full Name (acts as your signature/confirmation)", 'value' => $applicantSignatureName],
                        ['label' => 'Declaration Date', 'value' => $applicantSignatureDate],
                        ['label' => 'Parent/Guardian Name', 'value' => $parentGuardianName],
                        ['label' => 'Parent/Guardian Confirmation (acts as signature)', 'value' => $parentGuardianConfirmation],
                        ['label' => 'Parent/Guardian Date', 'value' => $parentGuardianDate],
                        ['label' => 'Position', 'value' => $position],
                        ['label' => 'Admin Notes', 'value' => $notes],
                    ];

                    $fields = [];
                    foreach ($rawFields as $row) {
                        $label = trim((string)($row['label'] ?? ''));
                        $value = trim((string)($row['value'] ?? ''));
                        if ($label === '' || $value === '') {
                            continue;
                        }
                        $fields[] = ['label' => $label, 'value' => $value];
                    }

                    $payload = [
                        'fields' => $fields,
                        'files' => [],
                        'manual_entry' => true,
                    ];

                    $parsedSubmittedAt = $submittedAt !== '' ? strtotime($submittedAt) : false;
                    if ($parsedSubmittedAt === false) {
                        $submittedAt = date('Y-m-d H:i:s');
                    } else {
                        $submittedAt = date('Y-m-d H:i:s', $parsedSubmittedAt);
                    }

                    $submission = [
                        'submitted_at' => $submittedAt,
                        'ip_address' => (string)$this->request->clientIp(),
                        'payload' => $payload,
                    ];

                    $submissions = $this->loadSquad247Submissions();
                    array_unshift($submissions, $submission);

                    if ($this->saveSquad247Submissions($submissions)) {
                        $this->Flash->success('Manual 24/7 application added successfully.');
                        return $this->redirect(['action' => 'squad247']);
                    }

                    $this->Flash->error('Unable to save manual 24/7 application right now. Please try again.');
                }
            }

            $posted = (array)$this->request->getData('Squad247', []);

            $normalizeRows = static function (array $rows, $firstKey, $secondKey) {
                $normalized = [];
                foreach ($rows as $row) {
                    if (!is_array($row)) {
                        continue;
                    }
                    $firstVal = trim((string)($row[$firstKey] ?? ''));
                    $secondVal = trim((string)($row[$secondKey] ?? ''));
                    if ($firstVal === '' && $secondVal === '') {
                        continue;
                    }
                    $normalized[] = [$firstKey => $firstVal, $secondKey => $secondVal];
                }
                return $normalized;
            };

            $normalizeLines = static function ($value) {
                $text = trim((string)$value);
                if ($text === '') {
                    return [];
                }

                $lines = preg_split('/\r\n|\r|\n/', $text);
                $normalized = [];
                foreach ($lines as $line) {
                    $line = trim((string)$line);
                    $line = preg_replace('/^[\-*\x{2022}\d]+[\.)\-\s]+/u', '', $line);
                    $line = trim((string)$line);
                    if ($line !== '') {
                        $normalized[] = $line;
                    }
                }
                return $normalized;
            };

            $nextData = [
                'convention_subtitle' => trim((string)($posted['convention_subtitle'] ?? '')),
                'convention_dates_message' => trim((string)($posted['convention_dates_message'] ?? $squad247Data['convention_dates_message'])),
                'convention_dates_message_enabled' => filter_var($posted['convention_dates_message_enabled'] ?? $squad247Data['convention_dates_message_enabled'], FILTER_VALIDATE_BOOLEAN),
                'application_intro' => trim((string)($posted['application_intro'] ?? '')),
                'success_requirements' => $normalizeLines($posted['success_requirements'] ?? ''),
                'successful_need_to' => $normalizeLines($posted['successful_need_to'] ?? ''),
                'important_note' => trim((string)($posted['important_note'] ?? '')),
                'applications_email' => trim((string)($posted['applications_email'] ?? '')),
                'applications_deadline' => trim((string)($posted['applications_deadline'] ?? '')),
                'page2_title' => trim((string)($posted['page2_title'] ?? '')),
                'page2_description' => trim((string)($posted['page2_description'] ?? '')),
                'applicant_must_provide' => $normalizeLines($posted['applicant_must_provide'] ?? ''),
                'blue_card_requirement' => trim((string)($posted['blue_card_requirement'] ?? '')),
                'payment_options' => trim((string)($posted['payment_options'] ?? '')),
                'regions_left' => $normalizeRows(isset($posted['regions_left']) && is_array($posted['regions_left']) ? $posted['regions_left'] : [], 'name', 'dates'),
                'regions_right' => $normalizeRows(isset($posted['regions_right']) && is_array($posted['regions_right']) ? $posted['regions_right'] : [], 'name', 'dates'),
                'fees' => $normalizeRows(isset($posted['fees']) && is_array($posted['fees']) ? $posted['fees'] : [], 'name', 'amount'),
            ];

            if ($nextData['convention_subtitle'] === '') {
                $nextData['convention_subtitle'] = $defaultData['convention_subtitle'];
            }
            foreach (['application_intro','important_note','applications_email','applications_deadline','page2_title','page2_description','blue_card_requirement','payment_options'] as $textKey) {
                if ($nextData[$textKey] === '') {
                    $nextData[$textKey] = $defaultData[$textKey];
                }
            }
            foreach (['success_requirements','successful_need_to','applicant_must_provide'] as $listKey) {
                if (empty($nextData[$listKey])) {
                    $nextData[$listKey] = $defaultData[$listKey];
                }
            }

            if ($nextData['convention_dates_message_enabled'] && $nextData['convention_dates_message'] === '') {
                $this->Flash->error('Enter a convention dates message before enabling it.');
                $squad247Data = $nextData;
            } elseif (empty($nextData['regions_left']) || empty($nextData['regions_right']) || empty($nextData['fees'])) {
                $this->Flash->error('Please provide at least one row for each section before saving.');
                $squad247Data = $nextData;
            } else {
                $encoded = json_encode($nextData, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                if ($encoded === false || file_put_contents($contentFile, $encoded, LOCK_EX) === false) {
                    $this->Flash->error('Unable to save 24/7 Squad information. Please try again.');
                    $squad247Data = $nextData;
                } else {
                    $this->Flash->success('24/7 Squad information updated successfully.');
                    return $this->redirect(['action' => 'squad247']);
                }
            }
        }

        $allSquad247Submissions = $this->loadSquad247Submissions();
        $filteredSquad247Submissions = $allSquad247Submissions;

        $selectedSquad247ConventionName = '';
        $selectedSquad247Aliases = array();
        $selectedSquad247SeasonDateRange = '';
        $sess_admin_header_season_id = $this->request->getSession()->read("sess_admin_header_season_id");
        if (!empty($sess_admin_header_season_id)) {
            $selectedConvSeason = $this->Conventionseasons->find()
                ->where(["Conventionseasons.id" => $sess_admin_header_season_id])
                ->contain(['Conventions'])
                ->first();
            if ($selectedConvSeason && !empty($selectedConvSeason->Conventions['name'])) {
                $selectedSquad247ConventionName = trim((string)$selectedConvSeason->Conventions['name']);
                $selectedSquad247Aliases = $this->resolveSquad247ConventionAliases($selectedSquad247ConventionName);

                $startDateText = '';
                $endDateText = '';
                if (!empty($selectedConvSeason->registration_start_date)) {
                    $startDateText = date('j M Y', strtotime((string)$selectedConvSeason->registration_start_date));
                }
                if (!empty($selectedConvSeason->registration_end_date)) {
                    $endDateText = date('j M Y', strtotime((string)$selectedConvSeason->registration_end_date));
                }
                if ($startDateText !== '' && $endDateText !== '') {
                    $selectedSquad247SeasonDateRange = $startDateText . ' - ' . $endDateText;
                } elseif ($startDateText !== '') {
                    $selectedSquad247SeasonDateRange = $startDateText;
                } elseif ($endDateText !== '') {
                    $selectedSquad247SeasonDateRange = $endDateText;
                }

                if ($selectedSquad247ConventionName !== '') {
                    $filteredSquad247Submissions = $this->filterSquad247SubmissionsForConvention($allSquad247Submissions, $selectedSquad247ConventionName);
                }
            }
        }

        $this->set('selectedSquad247ConventionName', $selectedSquad247ConventionName);
        $this->set('selectedSquad247Aliases', $selectedSquad247Aliases);
        $this->set('selectedSquad247SeasonDateRange', $selectedSquad247SeasonDateRange);
        $this->set('squad247Data', $squad247Data);
        $this->set('squad247Submissions', $filteredSquad247Submissions);
    }

    protected function squad247SubmissionsFile() {
        return TMP . 'squad247_submissions.json';
    }

    protected function loadSquad247Submissions() {
        $submissionsFile = $this->squad247SubmissionsFile();
        if (!is_file($submissionsFile)) {
            return array();
        }

        $decoded = json_decode((string)@file_get_contents($submissionsFile), true);
        return is_array($decoded) ? $decoded : array();
    }

    protected function decodeSquad247Payload($payload) {
        if (is_array($payload) && count($payload) === 1 && isset($payload[0]) && is_string($payload[0])) {
            $decodedPayload = json_decode($payload[0], true);
            if (is_array($decodedPayload)) {
                return $decodedPayload;
            }
        }

        if (is_string($payload)) {
            $decodedPayload = json_decode($payload, true);
            if (is_array($decodedPayload)) {
                return $decodedPayload;
            }
        }

        return is_array($payload) ? $payload : array();
    }

    protected function countSquad247SubmissionsForConvention(array $submissions, $selectedConventionName) {
        $selectedAliases = $this->resolveSquad247ConventionAliases((string)$selectedConventionName);
        if (empty($selectedAliases)) {
            return count($submissions);
        }

        $count = 0;
        foreach ($submissions as $submission) {
            $payload = $this->decodeSquad247Payload($submission['payload'] ?? array());
            $searchText = $this->extractSquad247SubmissionSearchText($payload);
            if ($searchText === '') {
                continue;
            }

            foreach ($selectedAliases as $alias) {
                if ($alias !== '' && strpos($searchText, $alias) !== false) {
                    $count++;
                    break;
                }
            }
        }

        return $count;
    }

    protected function filterSquad247SubmissionsForConvention(array $submissions, $selectedConventionName) {
        $selectedAliases = $this->resolveSquad247ConventionAliases((string)$selectedConventionName);
        if (empty($selectedAliases)) {
            return $submissions;
        }

        $filtered = array();
        foreach ($submissions as $index => $submission) {
            $payload = $this->decodeSquad247Payload($submission['payload'] ?? array());
            $searchText = $this->extractSquad247SubmissionSearchText($payload);
            if ($searchText === '') {
                continue;
            }

            foreach ($selectedAliases as $alias) {
                if ($alias !== '' && strpos($searchText, $alias) !== false) {
                    $filtered[$index] = $submission;
                    break;
                }
            }
        }

        return $filtered;
    }

    protected function extractSquad247SubmissionSearchText(array $payload) {
        $parts = array();

        if (!empty($payload['fields']) && is_array($payload['fields'])) {
            foreach ($payload['fields'] as $field) {
                if (!is_array($field)) {
                    continue;
                }

                $label = strtolower(trim((string)($field['label'] ?? '')));
                $value = strtolower(trim((string)($field['value'] ?? '')));
                if ($value === '') {
                    continue;
                }

                if (strpos($label, 'country') !== false || strpos($label, 'convention') !== false || strpos($label, 'region') !== false) {
                    $parts[] = $value;
                    continue;
                }

                if (in_array($value, ['indo', 'png', 'nz', 'aus', 'ck', 'slb', 'fiji'], true)) {
                    $parts[] = $value;
                }
            }
        }

        return implode(' ', $parts);
    }

    protected function resolveSquad247ConventionAliases($conventionName) {
        $name = strtolower(trim((string)$conventionName));
        if ($name === '') {
            return array();
        }

        $aliasMap = [
            'indonesia' => ['indonesia', 'indo'],
            'papua new guinea' => ['papua new guinea', 'png'],
            'new zealand' => ['new zealand', 'nz'],
            'australia' => ['australia', 'aus'],
            'fiji' => ['fiji'],
            'cook islands' => ['cook islands', 'cook', 'ck'],
            'solomon islands' => ['solomon islands', 'solomon', 'slb'],
        ];

        foreach ($aliasMap as $needle => $aliases) {
            if (strpos($name, $needle) !== false) {
                return $aliases;
            }
        }

        return array($name);
    }

    protected function saveSquad247Submissions(array $submissions) {
        return @file_put_contents(
            $this->squad247SubmissionsFile(),
            json_encode(array_values($submissions), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
        ) !== false;
    }

    public function squad247DeleteSubmission($index = null) {
        $this->request->allowMethod(['post', 'delete']);

        if (!is_numeric($index)) {
            $this->Flash->error('Invalid submission selected for deletion.');
            return $this->redirect(['action' => 'squad247']);
        }

        $submissionIndex = (int)$index;
        $submissions = $this->loadSquad247Submissions();

        if (!isset($submissions[$submissionIndex])) {
            $this->Flash->error('Submission not found. It may have already been deleted.');
            return $this->redirect(['action' => 'squad247']);
        }

        $submission = $submissions[$submissionIndex];
        $payload = $this->decodeSquad247Payload(isset($submission['payload']) ? $submission['payload'] : array());

        $uploadedFiles = isset($payload['files']) && is_array($payload['files']) ? $payload['files'] : array();
        $uploadsDir = WWW_ROOT . 'uploads' . DS . 'squad247' . DS;
        foreach ($uploadedFiles as $fileInfo) {
            $storedName = '';
            if (is_array($fileInfo) && !empty($fileInfo['stored_name'])) {
                $storedName = basename((string)$fileInfo['stored_name']);
            } elseif (is_array($fileInfo) && !empty($fileInfo['url'])) {
                $storedName = basename(parse_url((string)$fileInfo['url'], PHP_URL_PATH));
            }

            if ($storedName !== '') {
                $filePath = $uploadsDir . $storedName;
                if (is_file($filePath)) {
                    @unlink($filePath);
                }
            }
        }

        unset($submissions[$submissionIndex]);

        if ($this->saveSquad247Submissions($submissions)) {
            $this->Flash->success('24/7 submission deleted successfully.');
        } else {
            $this->Flash->error('Unable to delete the submission right now. Please try again.');
        }

        return $this->redirect(['action' => 'squad247']);
    }

    public function runninglist() {
        $this->set('title', ADMIN_TITLE . 'Running List');
        $this->viewBuilder()->setLayout('admin');
        $this->set('dashboard', '1');

        // Updated to use getSession()
        $sess_admin_header_season_id = $this->request->getSession()->read("sess_admin_header_season_id");
        if (empty($sess_admin_header_season_id)) {
            $this->Flash->error('Please select a convention season from the header first.');
            return $this->redirect(['action' => 'dashboard']);
        }

        $convSeasonD = $this->Conventionseasons->find()->where(['Conventionseasons.id' => $sess_admin_header_season_id])->first();
        if (!$convSeasonD) {
            $this->Flash->error('Selected convention season was not found.');
            return $this->redirect(['action' => 'dashboard']);
        }

        $condition = array();
        $condition[] = "(Conventionseasonevents.conventionseasons_id = '" . $convSeasonD->id . "')";

        $runningEventIdsWithEntries = $this->Eventsubmissions->find()
            ->select(['event_id'])
            ->where(['Eventsubmissions.conventionseason_id' => $convSeasonD->id])
            ->distinct(['event_id']);

        $conventionseasonevents = $this->Conventionseasonevents->find()
            ->contain(['Events'])
            ->innerJoinWith('Events', function ($q) {
                return $q->where(['Events.event_judging_type' => 'times']);
            })
            ->where($condition)
            ->where(['Conventionseasonevents.event_id IN' => $runningEventIdsWithEntries])
            ->order(["Conventionseasonevents.id" => "DESC"])
            ->all();

        $this->set('convSeasonD', $convSeasonD);
        $this->set('conventionseasonevents', $conventionseasonevents);
    }

    public function runninglistsave() {
        if (!$this->request->is('post')) {
            return $this->redirect(['action' => 'runninglist']);
        }

        $sess_admin_header_season_id = $this->request->getSession()->read("sess_admin_header_season_id");
        if (empty($sess_admin_header_season_id)) {
            $this->Flash->error('Please select a convention season from the header first.');
            return $this->redirect(['action' => 'dashboard']);
        }

        $convSeasonD = $this->Conventionseasons->find()->where(['Conventionseasons.id' => $sess_admin_header_season_id])->first();
        if (!$convSeasonD) {
            $this->Flash->error('Selected convention season was not found.');
            return $this->redirect(['action' => 'dashboard']);
        }

        $rows = (array)$this->request->getData('rows', []);
        if (empty($rows)) {
            $this->Flash->error('No running list changes were provided.');
            return $this->redirect(['action' => 'runninglist']);
        }

        $updated = 0;
        foreach ($rows as $cseId => $rowData) {
            if (!is_numeric($cseId) || (int)$cseId <= 0) {
                continue;
            }

            $orderValue = isset($rowData['order']) ? (int)$rowData['order'] : 0;
            if ($orderValue <= 0) {
                continue;
            }

            $result = $this->Conventionseasonevents->updateAll(
                [
                    'order' => $orderValue,
                    'modified' => date('Y-m-d H:i:s')
                ],
                [
                    'Conventionseasonevents.id' => (int)$cseId,
                    'Conventionseasonevents.conventionseasons_id' => $convSeasonD->id
                ]
            );

            if ($result) {
                $updated++;
            }
        }

        if ($updated > 0) {
            $this->Flash->success('Running order saved for ' . $updated . ' event(s).');
        } else {
            $this->Flash->error('No running order updates were applied.');
        }

        return $this->redirect(['action' => 'runninglist']);
    }

    public function runninglistprint($conventionSeasonEventId = null, $runnersPerHeat = null) {
        $this->set('title', ADMIN_TITLE . 'Running List Print');
        $this->viewBuilder()->setLayout('print_reports');

        $runnersPerHeat = (!empty($runnersPerHeat) && is_numeric($runnersPerHeat) && (int)$runnersPerHeat > 0)
            ? (int)$runnersPerHeat
            : null;

        // Updated to use getSession()
        $sess_admin_header_season_id = $this->request->getSession()->read("sess_admin_header_season_id");
        if (empty($sess_admin_header_season_id)) {
            $this->Flash->error('Please select a convention season from the header first.');
            return $this->redirect(['action' => 'dashboard']);
        }

        $convSeasonD = $this->Conventionseasons->find()->where(['Conventionseasons.id' => $sess_admin_header_season_id])->first();
        if (!$convSeasonD) {
            $this->Flash->error('Selected convention season was not found.');
            return $this->redirect(['action' => 'dashboard']);
        }

        if (empty($conventionSeasonEventId)) {
            $this->Flash->error('Invalid running event selected.');
            return $this->redirect(['action' => 'runninglist']);
        }

        $conventionSeasonEvent = $this->Conventionseasonevents->find()
            ->contain(['Events'])
            ->where([
                'Conventionseasonevents.id' => $conventionSeasonEventId,
                'Conventionseasonevents.conventionseasons_id' => $convSeasonD->id,
                'Events.event_judging_type' => 'times'
            ])
            ->first();

        if (!$conventionSeasonEvent) {
            $this->Flash->error('Running event not found.');
            return $this->redirect(['action' => 'runninglist']);
        }

        $eventSubmissions = $this->Eventsubmissions->find()
            ->contain(['Students', 'Users'])
            ->where([
                'Eventsubmissions.conventionseason_id' => $convSeasonD->id,
                'Eventsubmissions.event_id' => $conventionSeasonEvent->event_id
            ])
            ->order(['Students.first_name' => 'ASC', 'Students.last_name' => 'ASC'])
            ->all();

        $this->set('convSeasonD', $convSeasonD);
        $this->set('conventionSeasonEvent', $conventionSeasonEvent);
        $this->set('eventSubmissions', $eventSubmissions);
        $this->set('runnersPerHeat', $runnersPerHeat);
    }

    public function runninglistprintall($runnersPerHeat = null) {
        $this->set('title', ADMIN_TITLE . 'Running List Print All');
        $this->viewBuilder()->setLayout('print_reports');

        $runnersPerHeat = (!empty($runnersPerHeat) && is_numeric($runnersPerHeat) && (int)$runnersPerHeat > 0)
            ? (int)$runnersPerHeat
            : null;

        $heatMapRaw = (array)$this->request->getQuery('heatmap', []);
        $heatMap = [];
        foreach ($heatMapRaw as $cseId => $heatSize) {
            if (is_numeric($cseId) && is_numeric($heatSize) && (int)$cseId > 0 && (int)$heatSize > 0) {
                $heatMap[(int)$cseId] = (int)$heatSize;
            }
        }

        $orderMapRaw = (array)$this->request->getQuery('ordermap', []);
        $orderMap = [];
        foreach ($orderMapRaw as $cseId => $sortOrder) {
            if (is_numeric($cseId) && is_numeric($sortOrder) && (int)$cseId > 0 && (int)$sortOrder > 0) {
                $orderMap[(int)$cseId] = (int)$sortOrder;
            }
        }

        $eventOrderRaw = (array)$this->request->getQuery('eventorder', []);
        $eventOrder = [];
        foreach ($eventOrderRaw as $orderedEventId) {
            if (is_numeric($orderedEventId) && (int)$orderedEventId > 0) {
                $eventOrder[] = (int)$orderedEventId;
            }
        }

        $combineMapRaw = (array)$this->request->getQuery('combinemap', []);
        $combineMap = [];
        foreach ($combineMapRaw as $cseId => $combineKey) {
            if (!is_numeric($cseId) || (int)$cseId <= 0) {
                continue;
            }
            $normalizedKey = trim((string)$combineKey);
            if ($normalizedKey === '') {
                continue;
            }
            $combineMap[(int)$cseId] = substr($normalizedKey, 0, 20);
        }

        // Updated to use getSession()
        $sess_admin_header_season_id = $this->request->getSession()->read("sess_admin_header_season_id");
        if (empty($sess_admin_header_season_id)) {
            $this->Flash->error('Please select a convention season from the header first.');
            return $this->redirect(['action' => 'dashboard']);
        }

        $convSeasonD = $this->Conventionseasons->find()->where(['Conventionseasons.id' => $sess_admin_header_season_id])->first();
        if (!$convSeasonD) {
            $this->Flash->error('Selected convention season was not found.');
            return $this->redirect(['action' => 'dashboard']);
        }

        $runningEvents = $this->Conventionseasonevents->find()
            ->contain(['Events'])
            ->innerJoinWith('Events', function ($q) {
                return $q->where(['Events.event_judging_type' => 'times']);
            })
            ->where(['Conventionseasonevents.conventionseasons_id' => $convSeasonD->id])
            ->all()
            ->toArray();

        $eventOrderIndex = array_flip($eventOrder);
        usort($runningEvents, function ($left, $right) use ($eventOrderIndex, $orderMap) {
            $leftId = (int)$left->id;
            $rightId = (int)$right->id;

            $leftSequence = $eventOrderIndex[$leftId] ?? PHP_INT_MAX;
            $rightSequence = $eventOrderIndex[$rightId] ?? PHP_INT_MAX;
            if ($leftSequence !== $rightSequence) {
                return $leftSequence <=> $rightSequence;
            }

            $leftOrder = $orderMap[$leftId] ?? PHP_INT_MAX;
            $rightOrder = $orderMap[$rightId] ?? PHP_INT_MAX;
            if ($leftOrder !== $rightOrder) {
                return $leftOrder <=> $rightOrder;
            }

            return $leftId <=> $rightId;
        });

        $raceGroups = [];
        foreach ($runningEvents as $eventRecord) {
            $eventRecordId = (int)$eventRecord->id;
            $groupKey = $combineMap[$eventRecordId] ?? '';
            if ($groupKey === '') {
                $groupKey = '__single_' . $eventRecordId;
            }

            if (!isset($raceGroups[$groupKey])) {
                $raceGroups[$groupKey] = [
                    'group_key' => $groupKey,
                    'events' => []
                ];
            }

            $raceGroups[$groupKey]['events'][] = $eventRecord;
        }

        $raceGroups = array_values($raceGroups);

        $eventIds = [];
        foreach ($runningEvents as $evt) {
            $eventIds[] = (int)$evt->event_id;
        }

        $submissionsByEvent = [];
        if (!empty($eventIds)) {
            $allSubmissions = $this->Eventsubmissions->find()
                ->contain(['Students', 'Users'])
                ->where([
                    'Eventsubmissions.conventionseason_id' => $convSeasonD->id,
                    'Eventsubmissions.event_id IN' => $eventIds
                ])
                ->order([
                    'Eventsubmissions.event_id' => 'ASC',
                    'Students.first_name' => 'ASC',
                    'Students.last_name' => 'ASC'
                ])
                ->all();

            foreach ($allSubmissions as $submission) {
                $evtId = (int)$submission->event_id;
                if (!isset($submissionsByEvent[$evtId])) {
                    $submissionsByEvent[$evtId] = [];
                }
                $submissionsByEvent[$evtId][] = $submission;
            }
        }

        $this->set('convSeasonD', $convSeasonD);
        $this->set('runningEvents', $runningEvents);
        $this->set('raceGroups', $raceGroups);
        $this->set('submissionsByEvent', $submissionsByEvent);
        $this->set('runnersPerHeat', $runnersPerHeat);
        $this->set('heatMap', $heatMap);
    }

    public function runninglistcsv($runnersPerHeat = null) {
        $runnersPerHeat = (!empty($runnersPerHeat) && is_numeric($runnersPerHeat) && (int)$runnersPerHeat > 0)
            ? (int)$runnersPerHeat
            : null;

        $heatMapRaw = (array)$this->request->getQuery('heatmap', []);
        $heatMap = [];
        foreach ($heatMapRaw as $cseId => $heatSize) {
            if (is_numeric($cseId) && is_numeric($heatSize) && (int)$cseId > 0 && (int)$heatSize > 0) {
                $heatMap[(int)$cseId] = (int)$heatSize;
            }
        }

        $orderMapRaw = (array)$this->request->getQuery('ordermap', []);
        $orderMap = [];
        foreach ($orderMapRaw as $cseId => $sortOrder) {
            if (is_numeric($cseId) && is_numeric($sortOrder) && (int)$cseId > 0 && (int)$sortOrder > 0) {
                $orderMap[(int)$cseId] = (int)$sortOrder;
            }
        }

        $eventOrderRaw = (array)$this->request->getQuery('eventorder', []);
        $eventOrder = [];
        foreach ($eventOrderRaw as $orderedEventId) {
            if (is_numeric($orderedEventId) && (int)$orderedEventId > 0) {
                $eventOrder[] = (int)$orderedEventId;
            }
        }

        $combineMapRaw = (array)$this->request->getQuery('combinemap', []);
        $combineMap = [];
        foreach ($combineMapRaw as $cseId => $combineKey) {
            if (!is_numeric($cseId) || (int)$cseId <= 0) {
                continue;
            }
            $normalizedKey = trim((string)$combineKey);
            if ($normalizedKey === '') {
                continue;
            }
            $combineMap[(int)$cseId] = substr($normalizedKey, 0, 20);
        }

        // Updated to use getSession()
        $sess_admin_header_season_id = $this->request->getSession()->read("sess_admin_header_season_id");
        if (empty($sess_admin_header_season_id)) {
            $this->Flash->error('Please select a convention season from the header first.');
            return $this->redirect(['action' => 'dashboard']);
        }

        $convSeasonD = $this->Conventionseasons->find()->where(['Conventionseasons.id' => $sess_admin_header_season_id])->first();
        if (!$convSeasonD) {
            $this->Flash->error('Selected convention season was not found.');
            return $this->redirect(['action' => 'dashboard']);
        }

        $runningEvents = $this->Conventionseasonevents->find()
            ->contain(['Events'])
            ->innerJoinWith('Events', function ($q) {
                return $q->where(['Events.event_judging_type' => 'times']);
            })
            ->where(['Conventionseasonevents.conventionseasons_id' => $convSeasonD->id])
            ->all()
            ->toArray();

        $eventOrderIndex = array_flip($eventOrder);
        usort($runningEvents, function ($left, $right) use ($eventOrderIndex, $orderMap) {
            $leftId = (int)$left->id;
            $rightId = (int)$right->id;

            $leftSequence = $eventOrderIndex[$leftId] ?? PHP_INT_MAX;
            $rightSequence = $eventOrderIndex[$rightId] ?? PHP_INT_MAX;
            if ($leftSequence !== $rightSequence) {
                return $leftSequence <=> $rightSequence;
            }

            $leftOrder = $orderMap[$leftId] ?? PHP_INT_MAX;
            $rightOrder = $orderMap[$rightId] ?? PHP_INT_MAX;
            if ($leftOrder !== $rightOrder) {
                return $leftOrder <=> $rightOrder;
            }

            return $leftId <=> $rightId;
        });

        $raceGroups = [];
        foreach ($runningEvents as $eventRecord) {
            $eventRecordId = (int)$eventRecord->id;
            $groupKey = $combineMap[$eventRecordId] ?? '';
            if ($groupKey === '') {
                $groupKey = '__single_' . $eventRecordId;
            }

            if (!isset($raceGroups[$groupKey])) {
                $raceGroups[$groupKey] = [
                    'group_key' => $groupKey,
                    'events' => []
                ];
            }

            $raceGroups[$groupKey]['events'][] = $eventRecord;
        }

        $raceGroups = array_values($raceGroups);

        $eventIds = [];
        foreach ($runningEvents as $evt) {
            $eventIds[] = (int)$evt->event_id;
        }

        $submissionsByEvent = [];
        if (!empty($eventIds)) {
            $allSubmissions = $this->Eventsubmissions->find()
                ->contain(['Students', 'Users'])
                ->where([
                    'Eventsubmissions.conventionseason_id' => $convSeasonD->id,
                    'Eventsubmissions.event_id IN' => $eventIds
                ])
                ->order([
                    'Eventsubmissions.event_id' => 'ASC',
                    'Students.first_name' => 'ASC',
                    'Students.last_name' => 'ASC'
                ])
                ->all();

            foreach ($allSubmissions as $submission) {
                $evtId = (int)$submission->event_id;
                if (!isset($submissionsByEvent[$evtId])) {
                    $submissionsByEvent[$evtId] = [];
                }
                $submissionsByEvent[$evtId][] = $submission;
            }
        }

        $csvRows = [];
        $csvRows[] = [
            'Running Order',
            'Combine Group',
            'Race Name',
            'Event ID Numbers',
            'Qualifying Time',
            'Format',
            'Heat Number',
            'Total Heats',
            'Lane',
            'Student Name',
            'Year of Birth',
            'School',
            'Source Event Name',
            'Source Event ID Number'
        ];

        foreach ($raceGroups as $raceGroup) {
            $groupEvents = isset($raceGroup['events']) && is_array($raceGroup['events']) ? $raceGroup['events'] : [];
            if (empty($groupEvents)) {
                continue;
            }

            $isCombinedRace = count($groupEvents) > 1;
            $firstEventRecord = $groupEvents[0];
            $firstEventD = $firstEventRecord->Events;

            $eventTitleParts = [];
            $eventCodeParts = [];
            $groupRows = [];
            $groupHeatSizeCandidates = [];
            $groupQualifyingRaw = null;

            foreach ($groupEvents as $groupEventRecord) {
                $groupEventD = $groupEventRecord->Events;
                $eventTitleParts[] = $groupEventD->event_name;
                $eventCodeParts[] = $groupEventD->event_id_number;

                $groupEventRows = isset($submissionsByEvent[(int)$groupEventRecord->event_id]) ? $submissionsByEvent[(int)$groupEventRecord->event_id] : [];
                $groupRows = array_merge($groupRows, $groupEventRows);

                $groupEventId = (int)$groupEventRecord->id;
                if (isset($heatMap[$groupEventId]) && (int)$heatMap[$groupEventId] > 0) {
                    $eventHeatSize = (int)$heatMap[$groupEventId];
                    $eventEntryCount = count($groupEventRows);
                    if (!$isCombinedRace || $eventHeatSize !== $eventEntryCount) {
                        $groupHeatSizeCandidates[] = $eventHeatSize;
                    }
                }

                if (empty($groupQualifyingRaw) && !empty($groupEventRecord->qualifying_time_score)) {
                    $groupQualifyingRaw = $groupEventRecord->qualifying_time_score;
                }
            }

            $displayEventName = $isCombinedRace
                ? 'Combined: ' . implode(' + ', $eventTitleParts)
                : $firstEventD->event_name;
            $displayEventCodes = implode(', ', $eventCodeParts);
            $qualifyingTime = !empty($groupQualifyingRaw) ? date('i:s', strtotime($groupQualifyingRaw)) : 'N/A';

            $uniqueRows = [];
            $seenStudents = [];
            foreach ($groupRows as $submission) {
                if (!empty($submission->student_id) && isset($seenStudents[$submission->student_id])) {
                    continue;
                }
                if (!empty($submission->student_id)) {
                    $seenStudents[$submission->student_id] = true;
                }
                $uniqueRows[] = $submission;
            }

            $entriesCount = count($uniqueRows);
            if ($entriesCount <= 0) {
                continue;
            }

            if (!empty($groupHeatSizeCandidates)) {
                $groupHeatSize = max($groupHeatSizeCandidates);
            } elseif ($isCombinedRace) {
                $groupHeatSize = $entriesCount;
            } else {
                $groupHeatSize = (int)($runnersPerHeat ?? 6);
            }

            if (!empty($groupHeatSize) && $groupHeatSize > 0 && $entriesCount > $groupHeatSize) {
                $heats = array_chunk($uniqueRows, $groupHeatSize);
                $isHeated = true;
            } else {
                $heats = [$uniqueRows];
                $isHeated = false;
            }

            $totalHeats = count($heats);
            $runningOrder = $orderMap[(int)$firstEventRecord->id] ?? '';
            $combineGroup = $raceGroup['group_key'] ?? '';
            if (strpos($combineGroup, '__single_') === 0) {
                $combineGroup = '';
            }

            foreach ($heats as $heatIndex => $heatRows) {
                $heatNumber = $heatIndex + 1;
                $formatLabel = $isHeated ? "Heat {$heatNumber} of {$totalHeats}" : 'FINAL';

                foreach ($heatRows as $laneIndex => $submission) {
                    $studentName = 'N/A';
                    $birthYear = '';
                    $schoolName = 'N/A';

                    if (!empty($submission->student_id) && !empty($submission->Students)) {
                        $studentName = trim(
                            ($submission->Students['first_name'] ?? '') . ' ' .
                            ($submission->Students['middle_name'] ?? '') . ' ' .
                            ($submission->Students['last_name'] ?? '')
                        );
                        $birthYear = !empty($submission->Students['birth_date']) ? date('Y', strtotime($submission->Students['birth_date'])) : '';
                    }

                    if (!empty($submission->Users['first_name'])) {
                        $schoolName = $submission->Users['first_name'];
                    }

                    $sourceEventName = 'N/A';
                    $sourceEventCode = 'N/A';
                    if (!empty($submission->event_id)) {
                        foreach ($groupEvents as $ge) {
                            if ((int)$ge->event_id === (int)$submission->event_id && !empty($ge->Events)) {
                                $sourceEventName = $ge->Events->event_name;
                                $sourceEventCode = $ge->Events->event_id_number;
                                break;
                            }
                        }
                    }

                    $csvRows[] = [
                        $runningOrder,
                        $combineGroup,
                        $displayEventName,
                        $displayEventCodes,
                        $qualifyingTime,
                        $formatLabel,
                        $heatNumber,
                        $totalHeats,
                        $laneIndex + 1,
                        $studentName,
                        $birthYear,
                        $schoolName,
                        $sourceEventName,
                        $sourceEventCode
                    ];
                }
            }
        }

        // Generate response stream for browser download integration
        $this->autoRender = false;
        $response = $this->response->withType('csv')
            ->withDownload('running_list_' . $convSeasonD->id . '.csv');
        
        $stream = fopen('php://temp', 'w+');
        foreach ($csvRows as $row) {
            fputcsv($stream, $row);
        }
        rewind($stream);
        $response = $response->withStringBody(stream_get_contents($stream));
        fclose($stream);
        
        return $response;
    }

    /**
     * Change email action
     * Allows admin to change their email address
     */
    public function changeEmail() {
        $this->viewBuilder()->setLayout('admin');
        $this->set('title', ADMIN_TITLE . 'Change Email');
        
        $adminId = $this->request->getSession()->read('admin_id');
        if (!$adminId) {
            return $this->redirect(['action' => 'login']);
        }

        $adminInfo = $this->Admins->find()->where(['Admins.id' => $adminId])->first();
        $admin = $this->Admins->newEntity([]);

        if ($this->request->is('post')) {
            $newEmail = $this->request->getData('Admins.new_email');
            $confirmEmail = $this->request->getData('Admins.conf_email');

            if ($newEmail !== $confirmEmail) {
                $this->Flash->error('New email and confirm email do not match.');
            } elseif (!filter_var($newEmail, FILTER_VALIDATE_EMAIL)) {
                $this->Flash->error('Invalid email format.');
            } else {
                $existingAdmin = $this->Admins->find()->where(['Admins.email' => $newEmail, 'Admins.id !=' => $adminId])->first();
                if ($existingAdmin) {
                    $this->Flash->error('This email is already in use.');
                } else {
                    $this->Admins->updateAll(['email' => $newEmail], ['id' => $adminId]);
                    $this->Flash->success('Email changed successfully.');
                    $adminInfo->email = $newEmail;
                }
            }
        }

        $this->set('admin', $admin);
        $this->set('adminInfo', $adminInfo);
    }

    /**
     * Change username action
     * Allows admin to change their username
     */
    public function changeUsername() {
        $this->viewBuilder()->setLayout('admin');
        $this->set('title', ADMIN_TITLE . 'Change Username');
        
        $adminId = $this->request->getSession()->read('admin_id');
        if (!$adminId) {
            return $this->redirect(['action' => 'login']);
        }

        $adminInfo = $this->Admins->find()->where(['Admins.id' => $adminId])->first();
        $admin = $this->Admins->newEntity([]);

        if ($this->request->is('post')) {
            $newUsername = $this->request->getData('Admins.new_username');
            $confirmUsername = $this->request->getData('Admins.conf_username');

            if ($newUsername !== $confirmUsername) {
                $this->Flash->error('New username and confirm username do not match.');
            } elseif (strlen($newUsername) < 3) {
                $this->Flash->error('Username must be at least 3 characters.');
            } else {
                $existingAdmin = $this->Admins->find()->where(['Admins.username' => $newUsername, 'Admins.id !=' => $adminId])->first();
                if ($existingAdmin) {
                    $this->Flash->error('This username is already in use.');
                } else {
                    $this->Admins->updateAll(['username' => $newUsername], ['id' => $adminId]);
                    $this->request->getSession()->write('admin_username', $newUsername);
                    $this->Flash->success('Username changed successfully.');
                    $adminInfo->username = $newUsername;
                }
            }
        }

        $this->set('admin', $admin);
        $this->set('adminInfo', $adminInfo);
    }

    /**
     * Change password action
     * Allows admin to change their password
     */
    public function changePassword() {
        $this->viewBuilder()->setLayout('admin');
        $this->set('title', ADMIN_TITLE . 'Change Password');
        
        $adminId = $this->request->getSession()->read('admin_id');
        if (!$adminId) {
            return $this->redirect(['action' => 'login']);
        }

        $adminInfo = $this->Admins->find()->where(['Admins.id' => $adminId])->first();
        $admin = $this->Admins->newEntity([]);

        if ($this->request->is('post')) {
            $actionType = (string)$this->request->getData('action_type');

            if ($actionType === 'squad') {
                $squadNewPassword = (string)$this->request->getData('Admins.squad_new_password');
                $squadConfirmPassword = (string)$this->request->getData('Admins.squad_conf_password');

                if (strtolower((string)$adminInfo->username) === 'squad') {
                    $this->Flash->error('Squad user cannot reset this password from here.');
                } elseif ($squadNewPassword !== $squadConfirmPassword) {
                    $this->Flash->error('Squad new password and confirm password do not match.');
                } elseif (strlen($squadNewPassword) < 6) {
                    $this->Flash->error('Squad password must be at least 6 characters.');
                } else {
                    $squadAdmin = $this->Admins->find()->where(['Admins.username' => 'squad'])->first();
                    if (!$squadAdmin) {
                        $this->Flash->error('Squad user account not found.');
                    } else {
                        $salt = uniqid(mt_rand(), true);
                        $hashedPassword = crypt($squadNewPassword, '$2a$07$' . $salt . '$');
                        $this->Admins->updateAll(['password' => $hashedPassword], ['id' => $squadAdmin->id]);
                        $this->Flash->success('Squad password changed successfully.');
                    }
                }
            } else {
                $currentPassword = (string)$this->request->getData('Admins.current_password');
                if ($currentPassword === '') {
                    $currentPassword = (string)$this->request->getData('Admins.old_password');
                }
                $newPassword = (string)$this->request->getData('Admins.new_password');
                $confirmPassword = (string)$this->request->getData('Admins.conf_password');

                if (crypt($currentPassword, $adminInfo->password) != $adminInfo->password) {
                    $this->Flash->error('Current password is incorrect.');
                } elseif ($newPassword !== $confirmPassword) {
                    $this->Flash->error('New password and confirm password do not match.');
                } elseif (strlen($newPassword) < 6) {
                    $this->Flash->error('Password must be at least 6 characters.');
                } else {
                    $salt = uniqid(mt_rand(), true);
                    $hashedPassword = crypt($newPassword, '$2a$07$' . $salt . '$');
                    $this->Admins->updateAll(['password' => $hashedPassword], ['id' => $adminId]);
                    $this->Flash->success('Password changed successfully.');
                }
            }
        }

        $this->set('admin', $admin);
        $this->set('adminInfo', $adminInfo);
    }

    /**
     * Settings action
     * Admin settings management
     */
    public function settings() {
        $this->viewBuilder()->setLayout('admin');
        $this->set('title', ADMIN_TITLE . 'Settings');
        
        $adminId = $this->request->getSession()->read('admin_id');
        if (!$adminId) {
            return $this->redirect(['action' => 'login']);
        }

        $adminInfo = $this->Admins->find()->where(['Admins.id' => $adminId])->first();
        $this->set('adminInfo', $adminInfo);
    }

    public function videos() {
        $this->viewBuilder()->setLayout('admin');
        $this->set('title', ADMIN_TITLE . 'Dashboard Videos');

        $settingsColumns = (array)$this->Settings->getSchema()->columns();
        $hasVideoLinksJson = in_array('video_links_json', $settingsColumns, true);
        $videoLinksFile = WWW_ROOT . 'files' . DS . 'dashboard_video_links.json';

        $adminId = $this->request->getSession()->read('admin_id');
        if (!$adminId) {
            return $this->redirect(['action' => 'login']);
        }

        $settingsInfo = $this->Settings->find()->where(['Settings.id' => 1])->first();
        if (!$settingsInfo) {
            $this->Flash->error('Settings record not found.');
            return $this->redirect(['action' => 'dashboard']);
        }

        $videoLinks = [];
        if (is_file($videoLinksFile)) {
            $fileVideoLinks = json_decode((string)@file_get_contents($videoLinksFile), true);
            if (is_array($fileVideoLinks)) {
                $videoLinks = array_values(array_filter(array_map('trim', $fileVideoLinks), static function ($value) {
                    return $value !== '';
                }));
            }
        }

        if (empty($videoLinks) && $hasVideoLinksJson && !empty($settingsInfo->video_links_json)) {
            $decodedLinks = json_decode((string)$settingsInfo->video_links_json, true);
            if (is_array($decodedLinks)) {
                $videoLinks = array_values(array_filter(array_map('trim', $decodedLinks), static function ($value) {
                    return $value !== '';
                }));
            }
        }

        if (empty($videoLinks)) {
            for ($i = 1; $i <= 9; $i++) {
                $fieldName = 'video_link_' . $i;
                $fieldValue = isset($settingsInfo->{$fieldName}) ? trim((string)$settingsInfo->{$fieldName}) : '';
                if ($fieldValue !== '') {
                    $videoLinks[] = $fieldValue;
                }
            }
        }

        if ($this->request->is('post')) {
            $settingsData = (array)$this->request->getData('Settings', []);
            $submittedVideoLinks = isset($settingsData['video_links']) && is_array($settingsData['video_links']) ? $settingsData['video_links'] : [];
            $submittedVideoLinks = array_values(array_filter(array_map('trim', $submittedVideoLinks), static function ($value) {
                return $value !== '';
            }));

            $fields = [];
            if ($hasVideoLinksJson) {
                $fields['video_links_json'] = json_encode($submittedVideoLinks, JSON_UNESCAPED_SLASHES);
            }

            for ($i = 1; $i <= 9; $i++) {
                $fieldName = 'video_link_' . $i;
                if (in_array($fieldName, $settingsColumns, true)) {
                    $fields[$fieldName] = isset($submittedVideoLinks[$i - 1]) ? $submittedVideoLinks[$i - 1] : null;
                }
            }

            $fields['modified'] = date('Y-m-d H:i:s');
            $this->Settings->updateAll($fields, ['Settings.id' => 1]);

            @file_put_contents($videoLinksFile, json_encode($submittedVideoLinks, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

            $this->Flash->success('Dashboard video links updated successfully.');
            return $this->redirect(['action' => 'videos']);
        }

        $this->set('settingsInfo', $settingsInfo);
        $this->set('videoLinks', $videoLinks);
        $this->set('manageConfig', '1');
        $this->set('videos', '1');
    }

    /**
     * Post info action
     * Post information management
     */
    public function postinfo() {
        $this->viewBuilder()->setLayout('admin');
        $this->set('title', ADMIN_TITLE . 'Post Information');
        
        $adminId = $this->request->getSession()->read('admin_id');
        if (!$adminId) {
            return $this->redirect(['action' => 'login']);
        }

        $adminInfo = $this->Admins->find()->where(['Admins.id' => $adminId])->first();
        $this->set('adminInfo', $adminInfo);
    }

    /**
     * Convention Season Report
     * Shows statistics for a selected convention season
     */
    public function report() {
        $this->viewBuilder()->setLayout('admin');
        $this->set('title', ADMIN_TITLE . 'Convention Report');
        $this->set('report', '1');

        $selectedReportYear = $this->_resolveReportYearSelection();

        $reportYearOptions = [];
        $seasonYears = $this->Conventionseasons->find()
            ->select(['season_year'])
            ->where(['Conventionseasons.season_year IS NOT' => null])
            ->group(['Conventionseasons.season_year'])
            ->order(['Conventionseasons.season_year' => 'DESC'])
            ->all();
        foreach ($seasonYears as $seasonYearRow) {
            $yearValue = (int)$seasonYearRow->season_year;
            if ($yearValue > 0) {
                $reportYearOptions[$yearValue] = (string)$yearValue;
            }
        }

        $reportConventionOptions = [];
        $conventionSeasonRows = $this->Conventionseasons->find()
            ->select(['Conventionseasons.id', 'Conventionseasons.season_year', 'Conventions.name'])
            ->contain(['Conventions'])
            ->where(['Conventionseasons.season_year IS NOT' => null])
            ->order(['Conventionseasons.season_year' => 'DESC', 'Conventions.name' => 'ASC'])
            ->all();
        foreach ($conventionSeasonRows as $conventionSeasonRow) {
            $conventionName = trim((string)($conventionSeasonRow->Conventions['name'] ?? ''));
            $reportConventionOptions[] = [
                'id' => (int)$conventionSeasonRow->id,
                'year' => (int)$conventionSeasonRow->season_year,
                'name' => $conventionName !== '' ? $conventionName : 'Convention #' . (int)$conventionSeasonRow->id,
            ];
        }

        $selectedReportType = $this->_resolveReportType();
        $selectedConventionSeasonId = $selectedReportType === 'convention'
            ? (int)$this->request->getQuery('conventionseason_id', 0)
            : 0;

        $this->set('reportYearOptions', $reportYearOptions);
        $this->set('selectedReportYear', $selectedReportYear);
        $this->set('reportConventionOptions', $reportConventionOptions);
        $this->set('selectedReportType', $selectedReportType);
        $this->set('selectedConventionSeasonId', $selectedConventionSeasonId);

        // Default values when no season is selected yet.
        $this->set('conv_season', null);
        $this->set('total_schools', 0);
        $this->set('total_students', 0);
        $this->set('total_supervisors', 0);
        $this->set('total_judges', 0);
        $this->set('total_visitors', 0);
        $this->set('students_20_events', 0);
        $this->set('students_11_15_events', 0);
        $this->set('students_5_10_events', 0);
        $this->set('first_place_winners', 0);
        $this->set('second_place_winners', 0);
        $this->set('third_place_winners', 0);
        $this->set('fourth_place_winners', 0);
        $this->set('fifth_place_winners', 0);
        $this->set('sixth_place_winners', 0);
        $this->set('silver_apple_count', 0);
        $this->set('golden_awards_count', 0);
        $this->set('total_entries', 0);
        $this->set('convention_date_lines', []);
        $this->set('hasReportData', false);

        if ($selectedReportYear <= 0) {
            return;
        }

        $this->request->getSession()->write('sess_admin_report_year', $selectedReportYear);

        if ($selectedReportType === 'convention' && $selectedConventionSeasonId <= 0) {
            $this->Flash->error('Please select a convention for the individual report.');
            return;
        }

        $reportData = $this->_buildConventionYearReportData($selectedReportYear, $selectedConventionSeasonId);
        if (empty($reportData['hasReportData'])) {
            $this->Flash->error($selectedConventionSeasonId > 0
                ? 'No report data found for the selected convention and year.'
                : 'No report data found for the selected year.');
            return;
        }

        $this->set('conv_season', $reportData['conv_season']);
        $this->set('total_schools', $reportData['total_schools']);
        $this->set('total_students', $reportData['total_students']);
        $this->set('total_supervisors', $reportData['total_supervisors']);
        $this->set('total_judges', $reportData['total_judges']);
        $this->set('total_visitors', $reportData['total_visitors']);
        $this->set('students_20_events', $reportData['students_20_events']);
        $this->set('students_11_15_events', $reportData['students_11_15_events']);
        $this->set('students_5_10_events', $reportData['students_5_10_events']);
        $this->set('first_place_winners', $reportData['first_place_winners']);
        $this->set('second_place_winners', $reportData['second_place_winners']);
        $this->set('third_place_winners', $reportData['third_place_winners']);
        $this->set('fourth_place_winners', $reportData['fourth_place_winners']);
        $this->set('fifth_place_winners', $reportData['fifth_place_winners']);
        $this->set('sixth_place_winners', $reportData['sixth_place_winners']);
        $this->set('silver_apple_count', $reportData['silver_apple_count']);
        $this->set('golden_awards_count', $reportData['golden_awards_count']);
        $this->set('total_entries', $reportData['total_entries']);
        $this->set('convention_date_lines', $reportData['convention_date_lines']);
        $this->set('hasReportData', true);
    }

    public function downloadReport() {
        $selectedReportYear = $this->_resolveReportYearSelection();
        if ($selectedReportYear <= 0) {
            $this->Flash->error('Please select a convention year first.');
            return $this->redirect(['action' => 'report']);
        }

        $conventionSeasonId = $this->_resolveReportConventionSeasonId();
        $reportData = $this->_buildConventionYearReportData($selectedReportYear, $conventionSeasonId);
        if (empty($reportData['hasReportData'])) {
            $this->Flash->error('No report data found for the selected report.');
            return $this->redirect(['action' => 'report', '?' => $this->_reportQuery($selectedReportYear, $conventionSeasonId)]);
        }

        $pdf = $this->_generateProfessionalReportPDF(
            $reportData['conv_season'],
            $reportData['first_place_winners'],
            $reportData['second_place_winners'],
            $reportData['third_place_winners'],
            $reportData['fourth_place_winners'],
            $reportData['fifth_place_winners'],
            $reportData['sixth_place_winners'],
            $reportData['total_schools'],
            $reportData['total_students'],
            $reportData['total_supervisors'],
            $reportData['total_judges'],
            $reportData['total_visitors'],
            $reportData['students_20_events'],
            $reportData['students_11_15_events'],
            $reportData['students_5_10_events'],
            $reportData['silver_apple_count'],
            $reportData['golden_awards_count'],
            $reportData['total_entries'],
            $reportData['convention_date_lines']
        );

        // Output PDF for download
        $filename = 'convention_report_' . ($conventionSeasonId > 0 ? 'convention_' . $conventionSeasonId . '_' : 'overall_') . $selectedReportYear . '_' . date('Y-m-d_His') . '.pdf';
        $pdf->Output($filename, 'D');
        die();
    }

    public function previewReport()
    {
        // Check session
        if (!$this->request->getSession()->read('admin_id')) {
            return $this->redirect(['controller' => 'admins', 'action' => 'login']);
        }

        $selectedReportYear = $this->_resolveReportYearSelection();
        if ($selectedReportYear <= 0) {
            return $this->redirect(['controller' => 'admins', 'action' => 'report']);
        }

        $conventionSeasonId = $this->_resolveReportConventionSeasonId();
        $reportData = $this->_buildConventionYearReportData($selectedReportYear, $conventionSeasonId);
        if (empty($reportData['hasReportData'])) {
            return $this->redirect(['controller' => 'admins', 'action' => 'report', '?' => $this->_reportQuery($selectedReportYear, $conventionSeasonId)]);
        }

        $pdf = $this->_generateProfessionalReportPDF(
            $reportData['conv_season'],
            $reportData['first_place_winners'],
            $reportData['second_place_winners'],
            $reportData['third_place_winners'],
            $reportData['fourth_place_winners'],
            $reportData['fifth_place_winners'],
            $reportData['sixth_place_winners'],
            $reportData['total_schools'],
            $reportData['total_students'],
            $reportData['total_supervisors'],
            $reportData['total_judges'],
            $reportData['total_visitors'],
            $reportData['students_20_events'],
            $reportData['students_11_15_events'],
            $reportData['students_5_10_events'],
            $reportData['silver_apple_count'],
            $reportData['golden_awards_count'],
            $reportData['total_entries'],
            $reportData['convention_date_lines']
        );

        // Output PDF inline for preview
        $response = $this->response->withType('application/pdf');
        $response = $response->withStringBody($pdf->Output('', 'S'));
        return $response;
    }

    private function _resolveReportYearSelection(): int
    {
        $selectedYear = (int)$this->request->getQuery('convention_year', 0);
        if ($selectedYear > 0) {
            return $selectedYear;
        }

        $legacySeasonId = (int)$this->request->getQuery('convention_season_id', 0);
        if ($legacySeasonId > 0) {
            $legacySeason = $this->Conventionseasons->find()
                ->select(['season_year'])
                ->where(['Conventionseasons.id' => $legacySeasonId])
                ->first();
            if (!empty($legacySeason->season_year)) {
                return (int)$legacySeason->season_year;
            }
        }

        $sessionYear = (int)$this->request->getSession()->read('sess_admin_report_year');
        if ($sessionYear > 0) {
            return $sessionYear;
        }

        $sessionSeasonId = (int)$this->request->getSession()->read('sess_admin_header_season_id');
        if ($sessionSeasonId > 0) {
            $sessionSeason = $this->Conventionseasons->find()
                ->select(['season_year'])
                ->where(['Conventionseasons.id' => $sessionSeasonId])
                ->first();
            if (!empty($sessionSeason->season_year)) {
                return (int)$sessionSeason->season_year;
            }
        }

        return 0;
    }

    private function _resolveReportType(): string
    {
        return $this->request->getQuery('report_type') === 'convention' ? 'convention' : 'overall';
    }

    private function _resolveReportConventionSeasonId(): int
    {
        if ($this->_resolveReportType() !== 'convention') {
            return 0;
        }

        return max(0, (int)$this->request->getQuery('conventionseason_id', 0));
    }

    private function _reportQuery(int $selectedYear, int $conventionSeasonId): array
    {
        $query = ['convention_year' => $selectedYear];
        if ($conventionSeasonId > 0) {
            $query['report_type'] = 'convention';
            $query['conventionseason_id'] = $conventionSeasonId;
        }

        return $query;
    }

    private function _buildConventionYearReportData(int $selectedYear, int $conventionSeasonId = 0): array
    {
        $empty = [
            'hasReportData' => false,
            'conv_season' => null,
            'total_schools' => 0,
            'total_students' => 0,
            'total_supervisors' => 0,
            'total_judges' => 0,
            'total_visitors' => 0,
            'students_20_events' => 0,
            'students_11_15_events' => 0,
            'students_5_10_events' => 0,
            'first_place_winners' => 0,
            'second_place_winners' => 0,
            'third_place_winners' => 0,
            'fourth_place_winners' => 0,
            'fifth_place_winners' => 0,
            'sixth_place_winners' => 0,
            'silver_apple_count' => 0,
            'golden_awards_count' => 0,
            'total_entries' => 0,
            'convention_date_lines' => [],
        ];

        if ($selectedYear <= 0) {
            return $empty;
        }

        $seasonQuery = $this->Conventionseasons->find()
            ->select(['id', 'convention_id', 'season_year', 'registration_start_date', 'registration_end_date'])
            ->where(['Conventionseasons.season_year' => $selectedYear])
            ->order(['Conventionseasons.id' => 'DESC']);
        if ($conventionSeasonId > 0) {
            $seasonQuery->where(['Conventionseasons.id' => $conventionSeasonId]);
        }
        $seasonRows = $seasonQuery->all();

        if ($seasonRows->isEmpty()) {
            return $empty;
        }

        $seasonIds = [];
        $conventionIds = [];
        $seasonDateRangeByConvention = [];
        foreach ($seasonRows as $row) {
            $seasonIds[] = (int)$row->id;
            $conventionId = (int)$row->convention_id;
            if ($conventionId > 0) {
                $conventionIds[] = $conventionId;
                if (!isset($seasonDateRangeByConvention[$conventionId])) {
                    $seasonDateRangeByConvention[$conventionId] = [
                        'range' => '',
                        'sortTs' => PHP_INT_MAX,
                        'hasRange' => false,
                    ];
                }
                $formattedRegistrationRange = $this->_formatConventionDateBounds(
                    (string)$row->registration_start_date,
                    (string)$row->registration_end_date
                );
                if ($formattedRegistrationRange !== '' && !$seasonDateRangeByConvention[$conventionId]['hasRange']) {
                    $seasonDateRangeByConvention[$conventionId] = [
                        'range' => $formattedRegistrationRange,
                        'sortTs' => $this->_resolveDateBoundsSortTimestamp(
                            (string)$row->registration_start_date,
                            (string)$row->registration_end_date
                        ),
                        'hasRange' => true,
                    ];
                }
            }
        }
        $conventionIds = array_values(array_unique($conventionIds));

        // Individual reports restrict every statistic to the selected convention; overall reports cover the whole year.
        $conventionScope = static function (string $alias) use ($conventionSeasonId, $conventionIds): array {
            if ($conventionSeasonId <= 0) {
                return [];
            }

            return [$alias . '.convention_id IN' => $conventionIds ?: [0]];
        };

        $reportTitle = 'All Conventions';
        if ($conventionSeasonId > 0) {
            $selectedConvention = !empty($conventionIds)
                ? $this->Conventions->find()->select(['name'])->where(['Conventions.id' => $conventionIds[0]])->first()
                : null;
            $reportTitle = trim((string)($selectedConvention->name ?? '')) ?: 'Convention #' . $conventionSeasonId;
        }

        $convSeasonView = (object)[
            'season_year' => $selectedYear,
            'Conventions' => ['name' => $reportTitle],
        ];

        $listSchools = $this->Conventionregistrations->find()
            ->where(['Conventionregistrations.season_year' => $selectedYear] + $conventionScope('Conventionregistrations'))
            ->contain(['Users'])
            ->all();

        $total_schools = 0;
        $total_judges = 0;
        foreach ($listSchools as $school) {
            if (isset($school->Users) && $school->Users['user_type'] == 'School') {
                $total_schools++;
            }
            if (isset($school->Users) &&
                ($school->Users['user_type'] == 'Judge' || $school->Users['user_type'] == 'Teacher_Parent') &&
                $school->Users['is_judge'] == 1) {
                $total_judges++;
            }
        }

        $total_students = $this->Conventionregistrationstudents->find()
            ->select(['student_id'])
            ->where([
                'Conventionregistrationstudents.season_year' => $selectedYear,
                'student_id IS NOT' => null,
                'student_id >' => 0,
            ] + $conventionScope('Conventionregistrationstudents'))
            ->distinct(['student_id'])
            ->count();

        $total_supervisors = $this->Conventionregistrationteachers->find()
            ->where(['Conventionregistrationteachers.season_year' => $selectedYear] + $conventionScope('Conventionregistrationteachers'))
            ->count();

        $total_visitors = 0;
        try {
            $Visitors = $this->loadModel('Visitors');
            $total_visitors = $Visitors->find()
                ->where(['Visitors.season_year' => $selectedYear] + $conventionScope('Visitors'))
                ->count();
        } catch (\Exception $e) {
            $total_visitors = 0;
        }

        $students_20_events = 0;
        $students_11_15_events = 0;
        $students_5_10_events = 0;

        $studentEventCounts = $this->Crstudentevents->find()
            ->select(['student_id'])
            ->where([
                'conventionseason_id IN' => $seasonIds,
                'student_id IS NOT' => null,
                'student_id >' => 0,
            ])
            ->group(['student_id'])
            ->all();

        foreach ($studentEventCounts as $row) {
            if (empty($row->student_id)) {
                continue;
            }

            $eventCount = $this->Crstudentevents->find()
                ->where([
                    'conventionseason_id IN' => $seasonIds,
                    'student_id' => $row->student_id,
                ])
                ->select(['DISTINCT event_id'])
                ->count();

            if ($eventCount == 20) {
                $students_20_events++;
            } elseif ($eventCount >= 11 && $eventCount <= 15) {
                $students_11_15_events++;
            } elseif ($eventCount >= 5 && $eventCount <= 10) {
                $students_5_10_events++;
            }
        }

        $first_place = 0;
        $second_place = 0;
        $third_place = 0;
        $fourth_place = 0;
        $fifth_place = 0;
        $sixth_place = 0;
        try {
            $Resultpositions = $this->loadModel('Resultpositions');
            $positionScope = ['Resultpositions.season_year' => $selectedYear] + $conventionScope('Resultpositions');
            $first_place = $Resultpositions->find()->where(['position' => 1] + $positionScope)->count();
            $second_place = $Resultpositions->find()->where(['position' => 2] + $positionScope)->count();
            $third_place = $Resultpositions->find()->where(['position' => 3] + $positionScope)->count();
            $fourth_place = $Resultpositions->find()->where(['position' => 4] + $positionScope)->count();
            $fifth_place = $Resultpositions->find()->where(['position' => 5] + $positionScope)->count();
            $sixth_place = $Resultpositions->find()->where(['position' => 6] + $positionScope)->count();
        } catch (\Exception $e) {
            $first_place = 0;
            $second_place = 0;
            $third_place = 0;
            $fourth_place = 0;
            $fifth_place = 0;
            $sixth_place = 0;
        }

        $silver_apple = 0;
        $golden_awards = 0;
        $silver_apple_students = $this->Conventionregistrationstudents->find()
            ->where(['Conventionregistrationstudents.season_year' => $selectedYear] + $conventionScope('Conventionregistrationstudents'))
            ->all();

        foreach ($silver_apple_students as $reg) {
            $event_ids = !empty($reg->event_ids) ? explode(',', (string)$reg->event_ids) : [];
            if (in_array('336', $event_ids) || in_array('342', $event_ids)) {
                $silver_apple++;
            }

            $golden_event_ids = ['331', '337', '332', '338', '333', '339', '334', '340', '335', '341'];
            foreach ($event_ids as $eid) {
                if (in_array(trim((string)$eid), $golden_event_ids)) {
                    $golden_awards++;
                    break;
                }
            }
        }

        $total_entries = $this->Crstudentevents->find()
            ->where(['conventionseason_id IN' => $seasonIds])
            ->count();

        $conventionDateLines = [];
        if (!empty($conventionIds)) {
            $conventionNames = $this->Conventions->find()
                ->select(['id', 'name'])
                ->where(['Conventions.id IN' => $conventionIds])
                ->all()
                ->combine('id', 'name')
                ->toArray();

            $latestSchedulingByConvention = [];
            if (!empty($conventionIds)) {
                $Schedulings = $this->loadModel('Schedulings');
                $schedulingRows = $Schedulings->find()
                    ->select(['id', 'convention_id', 'start_date', 'number_of_days'])
                    ->where([
                        'Schedulings.season_year' => $selectedYear,
                        'Schedulings.convention_id IN' => $conventionIds,
                        'Schedulings.start_date IS NOT' => null,
                    ])
                    ->order(['Schedulings.id' => 'DESC'])
                    ->all();

                foreach ($schedulingRows as $schedulingRow) {
                    $conventionId = (int)$schedulingRow->convention_id;
                    if ($conventionId <= 0 || isset($latestSchedulingByConvention[$conventionId])) {
                        continue;
                    }
                    $latestSchedulingByConvention[$conventionId] = $schedulingRow;
                }
            }

            $conventionDateLineEntries = [];
            foreach ($conventionIds as $conventionId) {
                $conventionName = trim((string)($conventionNames[$conventionId] ?? ''));
                if ($conventionName === '') {
                    continue;
                }
                if ($this->_containsWholeWordTest($conventionName)) {
                    continue;
                }

                if (!empty($latestSchedulingByConvention[$conventionId])) {
                    $formattedRange = $this->_formatConventionDateRange(
                        (string)$latestSchedulingByConvention[$conventionId]->start_date,
                        (int)$latestSchedulingByConvention[$conventionId]->number_of_days
                    );
                    if ($formattedRange !== '') {
                        $conventionDateLineEntries[] = [
                            'line' => $conventionName . ' ' . $formattedRange,
                            'sortTs' => $this->_resolveSchedulingEndTimestamp($latestSchedulingByConvention[$conventionId]),
                        ];
                        continue;
                    }
                }

                if (!empty($seasonDateRangeByConvention[$conventionId]['range'])) {
                    $rangeText = (string)$seasonDateRangeByConvention[$conventionId]['range'];
                    $sortTimestamp = (int)($seasonDateRangeByConvention[$conventionId]['sortTs'] ?? PHP_INT_MAX);
                    $conventionDateLineEntries[] = [
                        'line' => $conventionName . ' (Registration: ' . $rangeText . ')',
                        'sortTs' => $sortTimestamp,
                    ];
                    continue;
                }

                $conventionDateLineEntries[] = [
                    'line' => $conventionName,
                    'sortTs' => PHP_INT_MAX,
                ];
            }

            usort($conventionDateLineEntries, function (array $a, array $b): int {
                return $a['sortTs'] <=> $b['sortTs'];
            });

            foreach ($conventionDateLineEntries as $entry) {
                $conventionDateLines[] = $entry['line'];
            }
        }

        return [
            'hasReportData' => true,
            'conv_season' => $convSeasonView,
            'total_schools' => $total_schools,
            'total_students' => $total_students,
            'total_supervisors' => $total_supervisors,
            'total_judges' => $total_judges,
            'total_visitors' => $total_visitors,
            'students_20_events' => $students_20_events,
            'students_11_15_events' => $students_11_15_events,
            'students_5_10_events' => $students_5_10_events,
            'first_place_winners' => $first_place,
            'second_place_winners' => $second_place,
            'third_place_winners' => $third_place,
            'fourth_place_winners' => $fourth_place,
            'fifth_place_winners' => $fifth_place,
            'sixth_place_winners' => $sixth_place,
            'silver_apple_count' => $silver_apple,
            'golden_awards_count' => $golden_awards,
            'total_entries' => $total_entries,
            'convention_date_lines' => $conventionDateLines,
        ];
    }

    private function _generateProfessionalReportPDF($convSD, $first_place, $second_place, $third_place,
        $fourth_place, $fifth_place, $sixth_place,
        $total_schools, $total_students, $total_supervisors, $total_judges, $total_visitors,
        $students_20_events, $students_11_15_events, $students_5_10_events,
        $silver_apple, $golden_awards, $total_entries, array $conventionDateLines = [])
    {
        $pdf = new \TCPDF();
        $pdf->SetCreator('ACP Live');
        $pdf->SetAuthor('Convention Management System');
        $pdf->SetTitle('Convention Report');
        $pdf->SetDefaultMonospacedFont(\PDF_FONT_MONOSPACED);
        $pdf->SetMargins(20, 20, 20);
        $pdf->SetAutoPageBreak(true, 10);
        $pdf->AddPage();

        // Professional header
        $pdf->SetFont('helvetica', 'B', 22);
        $pdf->SetTextColor(40, 40, 40);
        $pdf->Cell(0, 12, 'CONVENTION REPORT', 0, 1, 'C');
        
        $pdf->SetFont('helvetica', '', 12);
        $pdf->SetTextColor(80, 80, 80);
        $pdf->Cell(0, 8, h($convSD->Conventions['name']) . ' ' . $convSD->season_year, 0, 1, 'C');
        $pdf->Ln(3);

        if (!empty($conventionDateLines)) {
            $pdf->SetFont('helvetica', '', 10);
            $pdf->SetTextColor(70, 70, 70);
            foreach ($conventionDateLines as $line) {
                $pdf->Cell(0, 6, (string)$line, 0, 1, 'L');
            }
            $pdf->Ln(2);
        }

        // Detailed Sections
        $sections = [
            [
                'title' => 'PLACE WINNERS',
                'data' => [
                    ['1st', $first_place],
                    ['2nd', $second_place],
                    ['3rd', $third_place],
                    ['4th', $fourth_place],
                    ['5th', $fifth_place],
                    ['6th', $sixth_place],
                ]
            ],
            [
                'title' => 'CONVENTION REGISTRATIONS',
                'data' => [
                    ['Schools', $total_schools],
                    ['Students', $total_students],
                    ['Supervisors', $total_supervisors],
                    ['Judges', $total_judges],
                    ['Visitors', $total_visitors],
                ]
            ],
            [
                'title' => 'STUDENT EVENT DISTRIBUTION',
                'data' => [
                    ['Students with 20 Events', $students_20_events],
                    ['Students with 11-15 Events', $students_11_15_events],
                    ['Students with 5-10 Events', $students_5_10_events],
                ]
            ],
            [
                'title' => 'SCRIPTURE READING AWARDS',
                'data' => [
                    ['Silver Apple Readings', $silver_apple],
                    ['Golden Awards', $golden_awards],
                ]
            ],
            [
                'title' => 'EVENT REGISTRATIONS',
                'data' => [
                    ['Total Event Entries', $total_entries],
                ]
            ],
        ];

        $alternateBackground = false;
        foreach ($sections as $section) {
            // Section header with background
            $pdf->SetFont('helvetica', 'B', 11);
            $pdf->SetTextColor(40, 40, 40);
            if ($alternateBackground) {
                $pdf->SetFillColor(245, 245, 245);
            } else {
                $pdf->SetFillColor(235, 235, 235);
            }
            $pdf->Cell(0, 8, $section['title'], 0, 1, 'L', true);
            $pdf->Ln(2);

            // Section data
            $pdf->SetFont('helvetica', '', 10);
            $rowCount = 0;
            foreach ($section['data'] as $row) {
                $pdf->SetTextColor(40, 40, 40);
                $pdf->Cell(110, 7, $row[0], 0, 0, 'L');
                
                $pdf->SetTextColor(0, 0, 0);
                $pdf->SetFont('helvetica', 'B', 10);
                $pdf->Cell(50, 7, number_format($row[1]), 0, 1, 'R');
                $pdf->SetFont('helvetica', '', 10);
                $rowCount++;
            }
            
            $pdf->Ln(4);
            $alternateBackground = !$alternateBackground;
        }

        $pdf->Ln(8);

        // Events Coordinator Signature Section
        // Keep this block together so "Date" doesn't get pushed to a new page alone.
        $signatureBlockHeight = 28;
        $usableBottom = $pdf->getPageHeight() - $pdf->getBreakMargin();
        if (($pdf->GetY() + $signatureBlockHeight) > $usableBottom) {
            $pdf->AddPage();
        }

        $pdf->SetFont('helvetica', '', 10);
        $pdf->SetTextColor(0, 0, 0);
        $pdf->Cell(0, 8, 'Events Coordinator', 0, 1, 'L');
        $pdf->Ln(8);
        
        $pdf->SetDrawColor(64, 64, 64);
        $pdf->SetLineWidth(0.3);
        $pdf->Line(20, $pdf->GetY(), 90, $pdf->GetY());
        $pdf->Ln(2);
        
        $pdf->SetFont('helvetica', '', 8);
        $pdf->SetTextColor(100, 100, 100);
        $pdf->Cell(70, 5, 'Signature', 0, 1, 'L');
        
        // Add the date stamp below signature
        $pdf->SetFont('helvetica', '', 8);
        $pdf->SetTextColor(100, 100, 100);
        $pdf->Cell(70, 5, 'Date: ' . date('F d, Y'), 0, 1, 'L');

        return $pdf;
    }

    private function _formatConventionDateRange(string $startDate, int $numberOfDays): string
    {
        $startTs = strtotime($startDate);
        if ($startTs === false) {
            return '';
        }

        $days = max(1, $numberOfDays);
        $endTs = strtotime('+' . ($days - 1) . ' days', $startTs);
        if ($endTs === false) {
            $endTs = $startTs;
        }

        $startDay = (int)date('j', $startTs);
        $endDay = (int)date('j', $endTs);
        $startMonth = date('M', $startTs);
        $endMonth = date('M', $endTs);

        if (date('Y-m-d', $startTs) === date('Y-m-d', $endTs)) {
            return $this->_ordinalDay($startDay) . ' ' . $startMonth;
        }

        if ($startMonth === $endMonth) {
            return $this->_ordinalDay($startDay) . ' - ' . $this->_ordinalDay($endDay) . ' ' . $endMonth;
        }

        return $this->_ordinalDay($startDay) . ' ' . $startMonth . ' - ' . $this->_ordinalDay($endDay) . ' ' . $endMonth;
    }

    private function _formatConventionDateBounds(string $startDate, string $endDate): string
    {
        $startTs = strtotime($startDate);
        $endTs = strtotime($endDate);

        if ($startTs === false && $endTs === false) {
            return '';
        }
        if ($startTs === false) {
            return $this->_ordinalDay((int)date('j', $endTs)) . ' ' . date('M', $endTs);
        }
        if ($endTs === false) {
            return $this->_ordinalDay((int)date('j', $startTs)) . ' ' . date('M', $startTs);
        }

        if (date('Y-m-d', $startTs) === date('Y-m-d', $endTs)) {
            return $this->_ordinalDay((int)date('j', $startTs)) . ' ' . date('M', $startTs);
        }

        $startMonth = date('M', $startTs);
        $endMonth = date('M', $endTs);
        $startDayOrdinal = $this->_ordinalDay((int)date('j', $startTs));
        $endDayOrdinal = $this->_ordinalDay((int)date('j', $endTs));

        if ($startMonth === $endMonth) {
            return $startDayOrdinal . ' - ' . $endDayOrdinal . ' ' . $endMonth;
        }

        return $startDayOrdinal . ' ' . $startMonth . ' - ' . $endDayOrdinal . ' ' . $endMonth;
    }

    private function _ordinalDay(int $day): string
    {
        if ($day % 100 >= 11 && $day % 100 <= 13) {
            return $day . 'th';
        }

        switch ($day % 10) {
            case 1:
                return $day . 'st';
            case 2:
                return $day . 'nd';
            case 3:
                return $day . 'rd';
            default:
                return $day . 'th';
        }
    }

    private function _resolveDateBoundsSortTimestamp(string $startDate, string $endDate): int
    {
        $endTs = strtotime($endDate);
        if ($endTs !== false) {
            return $endTs;
        }

        $startTs = strtotime($startDate);
        if ($startTs !== false) {
            return $startTs;
        }

        return PHP_INT_MAX;
    }

    private function _resolveSchedulingEndTimestamp($schedulingRow): int
    {
        if (empty($schedulingRow) || empty($schedulingRow->start_date)) {
            return PHP_INT_MAX;
        }

        $startTs = strtotime((string)$schedulingRow->start_date);
        if ($startTs === false) {
            return PHP_INT_MAX;
        }

        $numberOfDays = max(1, (int)($schedulingRow->number_of_days ?? 1));
        $endTs = strtotime('+' . ($numberOfDays - 1) . ' days', $startTs);
        if ($endTs !== false) {
            return $endTs;
        }

        return $startTs;
    }

    private function _containsWholeWordTest(string $value): bool
    {
        return preg_match('/\btest\b/i', $value) === 1;
    }
}