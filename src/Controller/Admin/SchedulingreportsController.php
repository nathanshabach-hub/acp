<?php

namespace App\Controller\Admin;

use App\Controller\AppController;
use Cake\Core\Configure;
use Cake\Core\Configure\Engine\PhpConfig;

#[\AllowDynamicProperties]
class SchedulingreportsController extends AppController {

    public array $paginate = ['limit' => 50, 'order' => ['Schedulings.name' => 'asc']];

    //public $helpers = array('Javascript', 'Ajax');

    public function initialize(): void {
        parent::initialize();
		$this->loadComponent('RequestHandler');
		$this->loadComponent('PImage');
		$this->loadComponent('PImageTest');
        $this->loadComponent('Paginator');
        $this->loadComponent('Flash');
		
		$this->loadModel("Conventionseasons");
		$this->loadModel("Conventions");
		$this->loadModel("Conventionseasonevents");
		$this->loadModel("Conventionrooms");
		$this->loadModel("Conventionseasonroomevents");
		$this->loadModel("Conventionregistrations");
		$this->loadModel("Conventionregistrationteachers");
		$this->loadModel("Conventionregistrationstudents");
		$this->loadModel("Crstudentevents");
		$this->loadModel("Schedulingprogramnotes");
		$this->loadModel("Events");
		$this->loadModel("Schedulings");
		$this->loadModel("Schedulingtimings");
		$this->loadModel("Users");
    }

	private function parsePositiveInt(mixed $value): ?int
	{
		if ($value === null || $value === '') {
			return null;
		}
		if (is_string($value) && !preg_match('/^\d+$/', $value)) {
			return null;
		}
		$int = (int)$value;
		return $int > 0 ? $int : null;
	}

	private function sanitizeIdList(array $ids): array
	{
		$clean = [];
		foreach ($ids as $id) {
			$int = $this->parsePositiveInt($id);
			if ($int !== null) {
				$clean[$int] = $int;
			}
		}

		return array_values($clean);
	}

	private function schedulingSeasonScope(object $conventionSD): array
	{
		return [
			'Schedulingtimings.conventionseasons_id' => (int)$conventionSD->id,
			'Schedulingtimings.convention_id' => (int)$conventionSD->convention_id,
			'Schedulingtimings.season_id' => (int)$conventionSD->season_id,
			'Schedulingtimings.season_year' => (int)$conventionSD->season_year,
		];
	}
	
	/* By Students */
	public function bystudents($convention_season_slug=null) {
        $this->set('title', ADMIN_TITLE . 'Scheduling Reports By Schools/Students');
        $this->viewBuilder()->setLayout('admin');
		
        $this->set('manageConventions', '1');
        $this->set('conventionList', '1');
		
        $this->set('convention_season_slug', $convention_season_slug);
		
		$conventionSD = $this->Conventionseasons->find()->where(['Conventionseasons.slug' => $convention_season_slug])->contain(["Conventions"])->first();
		
		$this->set('conventionSD', $conventionSD);
		$this->set('convention_slug', $conventionSD->Conventions['slug']);
		
		// to fetch scheduling data and send to template
		$schedulingD = $this->Schedulings->find()->where(['Schedulings.conventionseasons_id' => $conventionSD->id])->first();
		$this->set('schedulingD', $schedulingD);
		
		// to get all the schools who participated in this convention season
		$arrSchoolList = array();
		$schoolsList = $this->Conventionregistrations->find()
			->where(['Conventionregistrations.conventionseason_id' => $conventionSD->id,
			'Conventionregistrations.status' => 1])
			->select(['user_id'])
			->all();
		foreach($schoolsList as $school)
		{
			$arrSchoolList[] = $school->user_id;
		}
		
		if(count($arrSchoolList)>0)
		{
			$schoolIds = $this->sanitizeIdList($arrSchoolList);
				
			$schoolsDD = $this->Users->find()
				->where([
					'Users.id IN' => $schoolIds ?: [0],
					'Users.user_type' => 'School',
				])
				->order(['Users.first_name' => 'ASC'])
				->all()
				->combine('id', 'first_name')
				->toArray();
			$this->set('schoolsDD', $schoolsDD);
		}
		else
		{
			$this->Flash->error('Sorry, no school found.');
			$this->redirect(['controller' => 'schedulings', 'action' => 'reports', $convention_season_slug]);
		}
		
		if ($this->request->is('post')) {
			
			//$this->prx($this->request->getData());
			
			$school_id 	= $this->request->getData()['Schedulingreports']['school_id'];
			$student_id = $this->request->getData()['Schedulingreports']['student_id'];
			$safeSchoolId = $this->parsePositiveInt($school_id);
			$safeStudentId = $this->parsePositiveInt($student_id) ?? 0;
			if ($safeSchoolId === null) {
				$this->Flash->error('Invalid school selected.');
				return $this->redirect(['controller' => 'schedulingreports', 'action' => 'bystudents', $convention_season_slug]);
			}
			
			$this->redirect(['controller' => 'schedulingreports', 'action' => 'bystudentsshow',$convention_season_slug,$safeSchoolId,$safeStudentId]);
		}
    }
	
	public function bystudentsshow($convention_season_slug=null,$school_id=null,$student_id=null) {
        $this->set('title', ADMIN_TITLE . 'Scheduling Reports By Students');
        $this->viewBuilder()->setLayout('admin');
		
        $this->set('manageConventions', '1');
        $this->set('conventionList', '1');
		
        $this->set('convention_season_slug', $convention_season_slug);
		$safeSchoolId = $this->parsePositiveInt($school_id);
		$safeStudentId = $this->parsePositiveInt($student_id);
		if ($safeSchoolId === null) {
			$this->Flash->error('Invalid school selected.');
			return $this->redirect(['controller' => 'schedulingreports', 'action' => 'bystudents', $convention_season_slug]);
		}
        $this->set('school_id', $safeSchoolId);
        $this->set('student_id', $safeStudentId);
		
		$conventionSD = $this->Conventionseasons->find()->where(['Conventionseasons.slug' => $convention_season_slug])->contain(["Conventions"])->first();
		
		$this->set('conventionSD', $conventionSD);
		$this->set('convention_slug', $conventionSD->Conventions['slug']);
		
		// to fetch scheduling data and send to template
		$schedulingD = $this->Schedulings->find()->where(['Schedulings.conventionseasons_id' => $conventionSD->id])->first();
		$this->set('schedulingD', $schedulingD);
		
		// to get school details
		$schoolD = $this->Users->find()->where(['Users.id' => $safeSchoolId])->first();
		$this->set('schoolD', $schoolD);
		
		// now get all students of this School
		$arrStudentsCS = array();
		$studentConditions = [
			'Conventionregistrationstudents.convention_id' => (int)$conventionSD->convention_id,
			'Conventionregistrationstudents.season_id' => (int)$conventionSD->season_id,
			'Conventionregistrationstudents.season_year' => (int)$conventionSD->season_year,
			'Conventionregistrationstudents.status' => 1,
			'Conventionregistrationstudents.student_id >' => 0,
			'Conventionregistrationstudents.user_id' => $safeSchoolId,
		];
		if($safeStudentId !== null)
		{
			$studentConditions['Conventionregistrationstudents.student_id'] = $safeStudentId;
		}
		
		$studentsCS = $this->Conventionregistrationstudents->find()
			->where($studentConditions)
			->select(['student_id'])
			->all();
		
		if($studentsCS)
		{
			foreach($studentsCS as $studentEV)
			{
				$arrStudentsCS[] = $studentEV->student_id;
			}
		}
		$studentIds = $this->sanitizeIdList($arrStudentsCS);
		
		
		// Now arrange students in alphabetical order
		$arrStudentNames = array();
		$arrStudentSorted 	= array();
		$studentsLSch  = $this->Users->find()
			->where(['Users.id IN' => $studentIds ?: [0]])
			->order(["Users.first_name" => "ASC", "Users.last_name" => "ASC"])
			->all();
		foreach($studentsLSch as $studentSort)
		{
			$arrStudentSorted[] = $studentSort->id;
			
			// save name of students
			$arrStudentNames[$studentSort->id] = $studentSort->first_name.' '.$studentSort->last_name;
		}
		$this->set('arrStudentSorted', $arrStudentSorted);
		$this->set('arrStudentNames', $arrStudentNames);
		
	}
	
	public function bystudentsshowprint($convention_season_slug=null,$school_id=null,$student_id=null) {
		
        $this->viewBuilder()->setLayout('print_reports');
		
		$this->set('convention_season_slug', $convention_season_slug);
		$safeSchoolId = $this->parsePositiveInt($school_id);
		$safeStudentId = $this->parsePositiveInt($student_id);
		if ($safeSchoolId === null) {
			$this->Flash->error('Invalid school selected.');
			return $this->redirect(['controller' => 'schedulingreports', 'action' => 'bystudents', $convention_season_slug]);
		}
        $this->set('school_id', $safeSchoolId);
        $this->set('student_id', $safeStudentId);
		
		$conventionSD = $this->Conventionseasons->find()->where(['Conventionseasons.slug' => $convention_season_slug])->contain(["Conventions"])->first();
		
		$this->set('conventionSD', $conventionSD);
		$this->set('convention_slug', $conventionSD->Conventions['slug']);
		
		// to fetch scheduling data and send to template
		$schedulingD = $this->Schedulings->find()->where(['Schedulings.conventionseasons_id' => $conventionSD->id])->first();
		$this->set('schedulingD', $schedulingD);
		
		// to get school details
		$schoolD = $this->Users->find()->where(['Users.id' => $safeSchoolId])->first();
		$this->set('schoolD', $schoolD);
		
		// now get all students of this School
		$arrStudentsCS = array();
		$studentConditions = [
			'Conventionregistrationstudents.convention_id' => (int)$conventionSD->convention_id,
			'Conventionregistrationstudents.season_id' => (int)$conventionSD->season_id,
			'Conventionregistrationstudents.season_year' => (int)$conventionSD->season_year,
			'Conventionregistrationstudents.status' => 1,
			'Conventionregistrationstudents.student_id >' => 0,
			'Conventionregistrationstudents.user_id' => $safeSchoolId,
		];
		if($safeStudentId !== null)
		{
			$studentConditions['Conventionregistrationstudents.student_id'] = $safeStudentId;
		}
		
		$studentsCS = $this->Conventionregistrationstudents->find()
			->where($studentConditions)
			->select(['student_id'])
			->all();
		
		if($studentsCS)
		{
			foreach($studentsCS as $studentEV)
			{
				$arrStudentsCS[] = $studentEV->student_id;
			}
		}
		$studentIds = $this->sanitizeIdList($arrStudentsCS);
		
		
		// Now arrange students in alphabetical order
		$arrStudentNames = array();
		$arrStudentSorted 	= array();
		$studentsLSch  = $this->Users->find()
			->where(['Users.id IN' => $studentIds ?: [0]])
			->order(["Users.first_name" => "ASC", "Users.last_name" => "ASC"])
			->all();
		foreach($studentsLSch as $studentSort)
		{
			$arrStudentSorted[] = $studentSort->id;
			
			// save name of students
			$arrStudentNames[$studentSort->id] = $studentSort->first_name.' '.$studentSort->last_name;
		}
		$this->set('arrStudentSorted', $arrStudentSorted);
		$this->set('arrStudentNames', $arrStudentNames);
		
	}
	
	/* By Schools */
	public function byschools($convention_season_slug=null) {
        $this->set('title', ADMIN_TITLE . 'Scheduling Reports By Schools');
        $this->viewBuilder()->setLayout('admin');
		
        $this->set('manageConventions', '1');
        $this->set('conventionList', '1');
		
        $this->set('convention_season_slug', $convention_season_slug);
		
		$conventionSD = $this->Conventionseasons->find()->where(['Conventionseasons.slug' => $convention_season_slug])->contain(["Conventions"])->first();
		
		$this->set('conventionSD', $conventionSD);
		$this->set('convention_slug', $conventionSD->Conventions['slug']);
		
		// to fetch scheduling data and send to template
		$schedulingD = $this->Schedulings->find()->where(['Schedulings.conventionseasons_id' => $conventionSD->id])->first();
		$this->set('schedulingD', $schedulingD);
		
		// to get all the schools who participated in this convention season
		$arrSchoolList = array();
		$schoolsList = $this->Conventionregistrations->find()
			->where(['Conventionregistrations.conventionseason_id' => $conventionSD->id,
			'Conventionregistrations.status' => 1])
			->select(['user_id'])
			->all();
		foreach($schoolsList as $school)
		{
			$arrSchoolList[] = $school->user_id;
		}
		
		if(count($arrSchoolList)>0)
		{
			$schoolIds = $this->sanitizeIdList($arrSchoolList);
				
			$schoolsDD = $this->Users->find()
				->where([
					'Users.id IN' => $schoolIds ?: [0],
					'Users.user_type' => 'School',
				])
				->order(['Users.first_name' => 'ASC'])
				->all()
				->combine('id', 'first_name')
				->toArray();
			$this->set('schoolsDD', $schoolsDD);
		}
		else
		{
			$this->Flash->error('Sorry, no school found.');
			$this->redirect(['controller' => 'schedulings', 'action' => 'reports', $convention_season_slug]);
		}
		
		if ($this->request->is('post')) {
			
			//$this->prx($this->request->getData());
			
			$school_id 	= $this->parsePositiveInt($this->request->getData()['Schedulingreports']['school_id'] ?? null);
			if ($school_id === null) {
				$this->Flash->error('Invalid school selected.');
				return $this->redirect(['controller' => 'schedulingreports', 'action' => 'byschools', $convention_season_slug]);
			}
			
			$this->redirect(['controller' => 'schedulingreports', 'action' => 'byschoolsshow',$convention_season_slug,$school_id]);
		}
    }
	
	public function byschoolsshow($convention_season_slug=null,$school_id=null) {
        $this->set('title', ADMIN_TITLE . 'Scheduling Reports By Schools');
        $this->viewBuilder()->setLayout('admin');
		
        $this->set('manageConventions', '1');
        $this->set('conventionList', '1');
		
        $this->set('convention_season_slug', $convention_season_slug);
		$safeSchoolId = $this->parsePositiveInt($school_id);
		if ($safeSchoolId === null) {
			$this->Flash->error('Invalid school selected.');
			return $this->redirect(['controller' => 'schedulingreports', 'action' => 'byschools', $convention_season_slug]);
		}
        $this->set('school_id', $safeSchoolId);
		
		$conventionSD = $this->Conventionseasons->find()->where(['Conventionseasons.slug' => $convention_season_slug])->contain(["Conventions"])->first();
		
		$this->set('conventionSD', $conventionSD);
		$this->set('convention_slug', $conventionSD->Conventions['slug']);
		
		// to fetch scheduling data and send to template
		$schedulingD = $this->Schedulings->find()->where(['Schedulings.conventionseasons_id' => $conventionSD->id])->first();
		$this->set('schedulingD', $schedulingD);
		
		// to get school details
		$schoolD = $this->Users->find()->where(['Users.id' => $safeSchoolId])->first();
		$this->set('schoolD', $schoolD);

		// Collect student IDs registered under this school for this season
		$studentIds = $this->Conventionregistrationstudents->find()
			->select(['student_id'])
			->where(['user_id' => $safeSchoolId, 'season_year' => $conventionSD->season_year, 'status' => 1, 'student_id >' => 0])
			->all()
			->extract('student_id')
			->toArray();

		// Match school-level (group) records OR student-level (individual) records
		$userIds = $this->sanitizeIdList(array_unique(array_merge([$safeSchoolId], $studentIds)));
		
		$schedulingTimingsList = $this->Schedulingtimings->find()
			->where($this->schedulingSeasonScope($conventionSD))
			->andWhere(function ($exp) use ($userIds) {
				return $exp->or([
					'Schedulingtimings.user_id IN' => $userIds ?: [0],
					'Schedulingtimings.user_id_opponent IN' => $userIds ?: [0],
				]);
			})
			->contain(["Events","Conventionrooms","Users","Opponentuser"])
			->order(["Schedulingtimings.sch_date_time" => "ASC"])
			->all();
		$this->set('schedulingTimingsList', $schedulingTimingsList);
	}
	
	public function byschoolsshowprint($convention_season_slug=null,$school_id=null) {
		
        $this->viewBuilder()->setLayout('print_reports');
		
        $this->set('convention_season_slug', $convention_season_slug);
		
		$conventionSD = $this->Conventionseasons->find()->where(['Conventionseasons.slug' => $convention_season_slug])->contain(["Conventions"])->first();
		
		$this->set('conventionSD', $conventionSD);
		$this->set('convention_slug', $conventionSD->Conventions['slug']);
		
		// to fetch scheduling data and send to template
		$schedulingD = $this->Schedulings->find()->where(['Schedulings.conventionseasons_id' => $conventionSD->id])->first();
		$this->set('schedulingD', $schedulingD);
		
		// to get school details
		$safeSchoolId = $this->parsePositiveInt($school_id);
		if ($safeSchoolId === null) {
			$this->Flash->error('Invalid school selected.');
			return $this->redirect(['controller' => 'schedulingreports', 'action' => 'byschools', $convention_season_slug]);
		}
		$schoolD = $this->Users->find()->where(['Users.id' => $safeSchoolId])->first();
		$this->set('schoolD', $schoolD);

		// Collect student IDs registered under this school for this season
		$studentIds = $this->Conventionregistrationstudents->find()
			->select(['student_id'])
			->where(['user_id' => $safeSchoolId, 'season_year' => $conventionSD->season_year, 'status' => 1, 'student_id >' => 0])
			->all()
			->extract('student_id')
			->toArray();

		// Match school-level (group) records OR student-level (individual) records
		$userIds = $this->sanitizeIdList(array_unique(array_merge([$safeSchoolId], $studentIds)));
		
		$schedulingTimingsList = $this->Schedulingtimings->find()
			->where($this->schedulingSeasonScope($conventionSD))
			->andWhere(function ($exp) use ($userIds) {
				return $exp->or([
					'Schedulingtimings.user_id IN' => $userIds ?: [0],
					'Schedulingtimings.user_id_opponent IN' => $userIds ?: [0],
				]);
			})
			->contain(["Events","Conventionrooms","Users","Opponentuser"])
			->order(["Schedulingtimings.sch_date_time" => "ASC"])
			->all();
		$this->set('schedulingTimingsList', $schedulingTimingsList);
	}
	
	
	/* By Events */
	public function byevents($convention_season_slug=null) {
        $this->set('title', ADMIN_TITLE . 'Scheduling Reports By Events/Sport');
        $this->viewBuilder()->setLayout('admin');
		
        $this->set('manageConventions', '1');
        $this->set('conventionList', '1');
		
        $this->set('convention_season_slug', $convention_season_slug);
		
		$conventionSD = $this->Conventionseasons->find()->where(['Conventionseasons.slug' => $convention_season_slug])->contain(["Conventions"])->first();
		
		$this->set('conventionSD', $conventionSD);
		$this->set('convention_slug', $conventionSD->Conventions['slug']);
		
		// to fetch scheduling data and send to template
		$schedulingD = $this->Schedulings->find()->where(['Schedulings.conventionseasons_id' => $conventionSD->id])->first();
		$this->set('schedulingD', $schedulingD);
		
		// To get list of events selected in this convention season
		$eventsList = array();
		$hasAthleticsSportsEvents = false;
		$conventionseasonevents = $this->Conventionseasonevents->find()->where(['Conventionseasonevents.conventionseasons_id' => $conventionSD->id])->contain(["Events"])->all();
		foreach($conventionseasonevents as $convseventrec)
		{
			$eventsList[$convseventrec->event_id] = $convseventrec->Events['event_name'].' ('.$convseventrec->Events['event_id_number'].')';
			$judgingType = trim((string)($convseventrec->Events['event_judging_type'] ?? ''));
			$divisionId = (int)($convseventrec->Events['division_id'] ?? 0);
			if (in_array($judgingType, ['times', 'distances', 'scores', 'soccer_kick'], true) || $divisionId === 12) {
				$hasAthleticsSportsEvents = true;
			}
		}
		asort($eventsList);
		if ($hasAthleticsSportsEvents) {
			$eventsList = ['athletics_sports_all' => 'Athletics & Sports (All Events PDF)'] + $eventsList;
		}
		$this->set('eventsList', $eventsList);
		
		
		if ($this->request->is('post')) {
			
			//$this->prx($this->request->getData());
			
			$event_id 	= (string)$this->request->getData()['Schedulingreports']['event_id'];
			if ($event_id === 'athletics_sports_all' || $event_id === 'athletics_all') {
				return $this->redirect(['controller' => 'schedulingreports', 'action' => 'byeventsathleticsprint', $convention_season_slug]);
			}
			$safeEventId = $this->parsePositiveInt($event_id);
			if ($safeEventId === null) {
				$this->Flash->error('Invalid event selected.');
				return $this->redirect(['controller' => 'schedulingreports', 'action' => 'byevents', $convention_season_slug]);
			}
			
			$this->redirect(['controller' => 'schedulingreports', 'action' => 'byeventsshow',$convention_season_slug,$safeEventId]);
		}
    }
	
	public function byeventsshow($convention_season_slug=null,$event_id=null) {
        $this->set('title', ADMIN_TITLE . 'Scheduling Reports By Events/Sport');
        $this->viewBuilder()->setLayout('admin');
		
        $this->set('manageConventions', '1');
        $this->set('conventionList', '1');
		
        $this->set('convention_season_slug', $convention_season_slug);
		$safeEventId = $this->parsePositiveInt($event_id);
		if ($safeEventId === null) {
			$this->Flash->error('Invalid event selected.');
			return $this->redirect(['controller' => 'schedulingreports', 'action' => 'byevents', $convention_season_slug]);
		}
        $this->set('event_id', $safeEventId);
		
		$conventionSD = $this->Conventionseasons->find()->where(['Conventionseasons.slug' => $convention_season_slug])->contain(["Conventions"])->first();
		
		$this->set('conventionSD', $conventionSD);
		$this->set('convention_slug', $conventionSD->Conventions['slug']);
		
		// to fetch scheduling data and send to template
		$schedulingD = $this->Schedulings->find()->where(['Schedulings.conventionseasons_id' => $conventionSD->id])->first();
		$this->set('schedulingD', $schedulingD);
		
		// to get school details
		$eventD = $this->Events->find()->where(['Events.id' => $safeEventId])->first();
		$this->set('eventD', $eventD);
		$this->set('eventStudentRows', $this->buildEventStudentRows($conventionSD, $safeEventId));
		
		$schedulingTimingsList = $this->Schedulingtimings->find()
			->where($this->schedulingSeasonScope($conventionSD))
			->andWhere(['Schedulingtimings.event_id' => $safeEventId])
			->contain(["Events","Conventionrooms","Users","Opponentuser"])
			->order(["Schedulingtimings.sch_date_time" => "ASC"])
			->all();
		$this->set('schedulingTimingsList', $schedulingTimingsList);
	}
	
	public function byeventsshowprint($convention_season_slug=null,$event_id=null) {
        
        $this->viewBuilder()->setLayout('print_reports');
		
        $this->set('convention_season_slug', $convention_season_slug);
		
		$conventionSD = $this->Conventionseasons->find()->where(['Conventionseasons.slug' => $convention_season_slug])->contain(["Conventions"])->first();
		
		$this->set('conventionSD', $conventionSD);
		$this->set('convention_slug', $conventionSD->Conventions['slug']);
		
		// to fetch scheduling data and send to template
		$schedulingD = $this->Schedulings->find()->where(['Schedulings.conventionseasons_id' => $conventionSD->id])->first();
		$this->set('schedulingD', $schedulingD);
		
		// to get school details
		$safeEventId = $this->parsePositiveInt($event_id);
		if ($safeEventId === null) {
			$this->Flash->error('Invalid event selected.');
			return $this->redirect(['controller' => 'schedulingreports', 'action' => 'byevents', $convention_season_slug]);
		}
		$eventD = $this->Events->find()->where(['Events.id' => $safeEventId])->first();
		$this->set('eventD', $eventD);
		$this->set('eventStudentRows', $this->buildEventStudentRows($conventionSD, $safeEventId));
		$this->set('eventStudentGroups', $this->buildEventStudentGroups($conventionSD, $safeEventId));
		$convSeasonEventD = $this->Conventionseasonevents->find()->where([
			'Conventionseasonevents.conventionseasons_id' => $conventionSD->id,
			'Conventionseasonevents.event_id' => $safeEventId,
		])->first();
		$this->set('convSeasonEventD', $convSeasonEventD);
		
		$this->set('event_id', $safeEventId);
		
		$schedulingTimingsList = $this->Schedulingtimings->find()
			->where($this->schedulingSeasonScope($conventionSD))
			->andWhere(['Schedulingtimings.event_id' => $safeEventId])
			->contain(["Events","Conventionrooms","Users","Opponentuser"])
			->order(["Schedulingtimings.sch_date_time" => "ASC"])
			->all();
		$this->set('schedulingTimingsList', $schedulingTimingsList);
	}

	public function byeventsathleticsprint($convention_season_slug = null) {
		$this->viewBuilder()->setLayout('print_reports');
		$this->set('convention_season_slug', $convention_season_slug);

		$conventionSD = $this->Conventionseasons->find()->where(['Conventionseasons.slug' => $convention_season_slug])->contain(['Conventions'])->first();
		if (!$conventionSD) {
			return $this->redirect(['controller' => 'conventions', 'action' => 'index']);
		}
		$this->set('conventionSD', $conventionSD);

		$convSeasonEvents = $this->Conventionseasonevents->find()
			->where(['Conventionseasonevents.conventionseasons_id' => $conventionSD->id])
			->contain(['Events'])
			->order(['Events.event_name' => 'ASC'])
			->all();

		$athleticsPackages = [];
		foreach ($convSeasonEvents as $convSeasonEvent) {
			$eventD = $convSeasonEvent->Events ?? null;
			if (!$eventD) {
				continue;
			}
			$judgingType = trim((string)($eventD->event_judging_type ?? ''));
			$divisionId = (int)($eventD->division_id ?? 0);
			if (!in_array($judgingType, ['times', 'distances', 'scores', 'soccer_kick'], true) && $divisionId !== 12) {
				continue;
			}

			$eventId = (int)($eventD->id ?? 0);
			if ($eventId <= 0) {
				continue;
			}

			$eventStudentGroups = $this->buildEventStudentGroups($conventionSD, $eventId);
			if (empty($eventStudentGroups)) {
				continue;
			}

			$athleticsPackages[] = [
				'eventD' => $eventD,
				'eventStudentGroups' => $eventStudentGroups,
				'convSeasonEventD' => $convSeasonEvent,
			];
		}

		$this->set('athleticsPackages', $athleticsPackages);
	}

	private function buildEventStudentRows($conventionSD, int $eventId): array {
		if (!$conventionSD || $eventId <= 0) {
			return [];
		}

		$eventRows = $this->Crstudentevents->find()
			->select(['student_id', 'user_id', 'group_name'])
			->where([
				'Crstudentevents.conventionseason_id' => $conventionSD->id,
				'Crstudentevents.convention_id' => $conventionSD->convention_id,
				'Crstudentevents.season_id' => $conventionSD->season_id,
				'Crstudentevents.season_year' => $conventionSD->season_year,
				'Crstudentevents.event_id' => $eventId,
				'Crstudentevents.student_id >' => 0,
			])
			->all();

		$studentIds = [];
		$schoolIds = [];
		foreach ($eventRows as $row) {
			$studentId = (int)($row->student_id ?? 0);
			$schoolId = (int)($row->user_id ?? 0);
			if ($studentId > 0) {
				$studentIds[] = $studentId;
			}
			if ($schoolId > 0) {
				$schoolIds[] = $schoolId;
			}
		}

		// Fallback: if registrations are incomplete, build participant IDs from scheduled matches.
		$scheduleRows = $this->Schedulingtimings->find()
			->select(['user_id', 'user_id_opponent', 'schedule_category', 'group_name', 'group_name_opponent'])
			->where([
				'Schedulingtimings.conventionseasons_id' => $conventionSD->id,
				'Schedulingtimings.convention_id' => $conventionSD->convention_id,
				'Schedulingtimings.season_id' => $conventionSD->season_id,
				'Schedulingtimings.season_year' => $conventionSD->season_year,
				'Schedulingtimings.event_id' => $eventId,
			])
			->all();

		foreach ($scheduleRows as $scheduleRow) {
			$scheduleCategory = (int)($scheduleRow->schedule_category ?? 0);
			if (in_array($scheduleCategory, [2, 4], true)) {
				$leftId = (int)($scheduleRow->user_id ?? 0);
				$rightId = (int)($scheduleRow->user_id_opponent ?? 0);
				if ($leftId > 0) {
					$studentIds[] = $leftId;
				}
				if ($rightId > 0) {
					$studentIds[] = $rightId;
				}
			}
		}
		$studentIds = array_values(array_unique($studentIds));
		$schoolIds = array_values(array_unique($schoolIds));

		$studentMap = [];
		if (!empty($studentIds)) {
			$studentRows = $this->Users->find()->select(['id', 'first_name', 'middle_name', 'last_name', 'birth_year'])->where(['Users.id IN' => $studentIds])->all();
			foreach ($studentRows as $studentRow) {
				$fullName = trim((string)$studentRow->first_name . ' ' . (string)$studentRow->middle_name . ' ' . (string)$studentRow->last_name);
				$studentMap[(int)$studentRow->id] = [
					'name' => $fullName,
					'birth_year' => trim((string)($studentRow->birth_year ?? '')),
				];
			}
		}

		$schoolMap = [];
		$studentSchoolMap = [];
		if (!empty($studentIds)) {
			$studentSchoolRows = $this->Conventionregistrationstudents->find()
				->select(['student_id', 'user_id'])
				->where([
					'Conventionregistrationstudents.convention_id' => $conventionSD->convention_id,
					'Conventionregistrationstudents.season_id' => $conventionSD->season_id,
					'Conventionregistrationstudents.season_year' => $conventionSD->season_year,
					'Conventionregistrationstudents.status' => 1,
					'Conventionregistrationstudents.student_id IN' => $studentIds,
				])
				->all();
			foreach ($studentSchoolRows as $studentSchoolRow) {
				$studentId = (int)($studentSchoolRow->student_id ?? 0);
				$schoolId = (int)($studentSchoolRow->user_id ?? 0);
				if ($studentId > 0 && $schoolId > 0) {
					$studentSchoolMap[$studentId] = $schoolId;
					$schoolIds[] = $schoolId;
				}
			}
		}
		$schoolIds = array_values(array_unique($schoolIds));
		if (!empty($schoolIds)) {
			$schoolRows = $this->Users->find()->select(['id', 'first_name'])->where(['Users.id IN' => $schoolIds])->all();
			foreach ($schoolRows as $schoolRow) {
				$schoolMap[(int)$schoolRow->id] = (string)$schoolRow->first_name;
			}
		}

		$uniqueRows = [];
		foreach ($eventRows as $row) {
			$studentId = (int)($row->student_id ?? 0);
			if ($studentId <= 0) {
				continue;
			}
			$schoolId = (int)($row->user_id ?? 0);
			$groupName = trim((string)($row->group_name ?? ''));
			$rowKey = $studentId . '|' . $schoolId;
			if (!isset($uniqueRows[$rowKey])) {
				$uniqueRows[$rowKey] = [
					'student_name' => (string)($studentMap[$studentId]['name'] ?? ('Student #' . $studentId)),
					'birth_year' => (string)($studentMap[$studentId]['birth_year'] ?? ''),
					'school_name' => (string)($schoolMap[$schoolId] ?? ''),
					'group_name' => $groupName,
				];
				continue;
			}

			// Prefer the explicit group when a duplicate student row has both blank and non-blank group values.
			if (($uniqueRows[$rowKey]['group_name'] ?? '') === '' && $groupName !== '') {
				$uniqueRows[$rowKey]['group_name'] = $groupName;
			}
		}

		// Add schedule-based participants that are not already included from registrations.
		foreach ($studentIds as $studentId) {
			if ($studentId <= 0) {
				continue;
			}
			$schoolId = (int)($studentSchoolMap[$studentId] ?? 0);
			$rowKey = $studentId . '|' . $schoolId;
			if (isset($uniqueRows[$rowKey])) {
				continue;
			}
			$uniqueRows[$rowKey] = [
				'student_name' => (string)($studentMap[$studentId]['name'] ?? ('Student #' . $studentId)),
				'birth_year' => (string)($studentMap[$studentId]['birth_year'] ?? ''),
				'school_name' => (string)($schoolMap[$schoolId] ?? ''),
				'group_name' => '',
			];
		}

		$rows = array_values($uniqueRows);
		usort($rows, function ($left, $right) {
			$cmp = strcasecmp((string)($left['student_name'] ?? ''), (string)($right['student_name'] ?? ''));
			if ($cmp !== 0) {
				return $cmp;
			}
			$cmpSchool = strcasecmp((string)($left['school_name'] ?? ''), (string)($right['school_name'] ?? ''));
			if ($cmpSchool !== 0) {
				return $cmpSchool;
			}
			return strcasecmp((string)($left['group_name'] ?? ''), (string)($right['group_name'] ?? ''));
		});

		return $rows;
	}

	private function buildEventStudentGroups($conventionSD, int $eventId): array {
		$rows = $this->buildEventStudentRows($conventionSD, $eventId);
		if (empty($rows)) {
			return [];
		}

		$grouped = [];
		foreach ($rows as $row) {
			$groupName = trim((string)($row['group_name'] ?? ''));
			$schoolName = trim((string)($row['school_name'] ?? ''));
			$groupKey = $groupName !== '' ? ('Group: ' . $groupName . '|' . $schoolName) : ('School: ' . $schoolName);

			if (!isset($grouped[$groupKey])) {
				$grouped[$groupKey] = [
					'group_label' => $groupName !== '' ? ('Group: ' . $groupName) : '',
					'school_name' => $schoolName,
					'students' => [],
				];
			}

			$grouped[$groupKey]['students'][] = [
				'birth_year' => (string)($row['birth_year'] ?? ''),
				'student_name' => (string)($row['student_name'] ?? ''),
			];
		}

		return array_values($grouped);
	}
	
	
	/* By Rooms/Location */
	public function byrooms($convention_season_slug=null) {
        $this->set('title', ADMIN_TITLE . 'Scheduling Reports By Rooms/Location');
        $this->viewBuilder()->setLayout('admin');
		
        $this->set('manageConventions', '1');
        $this->set('conventionList', '1');
		
        $this->set('convention_season_slug', $convention_season_slug);
		
		$conventionSD = $this->Conventionseasons->find()->where(['Conventionseasons.slug' => $convention_season_slug])->contain(["Conventions"])->first();
		
		$this->set('conventionSD', $conventionSD);
		$this->set('convention_slug', $conventionSD->Conventions['slug']);
		
		// to fetch scheduling data and send to template
		$schedulingD = $this->Schedulings->find()->where(['Schedulings.conventionseasons_id' => $conventionSD->id])->first();
		$this->set('schedulingD', $schedulingD);
		
		// To get list of rooms selected in this convention season
		$allRoomsArr = array();
		$roomsList = array();
		$conventionseasonroomevents = $this->Conventionseasonroomevents->find()->where(['Conventionseasonroomevents.conventionseasons_id' => $conventionSD->id])->contain(["Conventionrooms"])->all();
		foreach($conventionseasonroomevents as $convroomrec)
		{
			if(!in_array($convroomrec->room_id,$allRoomsArr))
			{
				$roomsList[$convroomrec->room_id] = $convroomrec->Conventionrooms['room_name'];
				
				$allRoomsArr[] = $convroomrec->room_id;
			}
			
		}
		asort($roomsList);
		$this->set('roomsList', $roomsList);
		
		
		if ($this->request->is('post')) {
			
			//$this->prx($this->request->getData());
			
			$room_id 	= $this->parsePositiveInt($this->request->getData()['Schedulingreports']['room_id'] ?? null);
			if ($room_id === null) {
				$this->Flash->error('Invalid room selected.');
				return $this->redirect(['controller' => 'schedulingreports', 'action' => 'byrooms', $convention_season_slug]);
			}
			
			$this->redirect(['controller' => 'schedulingreports', 'action' => 'byroomsshow',$convention_season_slug,$room_id]);
		}
    }
	
	public function byroomsshow($convention_season_slug=null,$room_id=null) {
        $this->set('title', ADMIN_TITLE . 'Scheduling Reports By Rooms/Location');
        $this->viewBuilder()->setLayout('admin');
		
        $this->set('manageConventions', '1');
        $this->set('conventionList', '1');
		
        $this->set('convention_season_slug', $convention_season_slug);
		$safeRoomId = $this->parsePositiveInt($room_id);
		if ($safeRoomId === null) {
			$this->Flash->error('Invalid room selected.');
			return $this->redirect(['controller' => 'schedulingreports', 'action' => 'byrooms', $convention_season_slug]);
		}
        $this->set('room_id', $safeRoomId);
		
		$conventionSD = $this->Conventionseasons->find()->where(['Conventionseasons.slug' => $convention_season_slug])->contain(["Conventions"])->first();
		
		$this->set('conventionSD', $conventionSD);
		$this->set('convention_slug', $conventionSD->Conventions['slug']);
		
		// to fetch scheduling data and send to template
		$schedulingD = $this->Schedulings->find()->where(['Schedulings.conventionseasons_id' => $conventionSD->id])->first();
		$this->set('schedulingD', $schedulingD);
		
		// to get school details
		$roomD = $this->Conventionrooms->find()->where(['Conventionrooms.id' => $safeRoomId])->first();
		$this->set('roomD', $roomD);
		
		$schedulingTimingsList = $this->Schedulingtimings->find()
			->where($this->schedulingSeasonScope($conventionSD))
			->andWhere(['Schedulingtimings.room_id' => $safeRoomId])
			->contain(["Events","Conventionrooms","Users","Opponentuser"])
			->order(["Schedulingtimings.sch_date_time" => "ASC"])
			->all();
		$this->set('schedulingTimingsList', $schedulingTimingsList);
	}
	
	public function byroomsshowprint($convention_season_slug=null,$room_id=null) {
        
        $this->viewBuilder()->setLayout('print_reports');
        $this->set('conventionList', '1');
		
        $this->set('convention_season_slug', $convention_season_slug);
		$safeRoomId = $this->parsePositiveInt($room_id);
		if ($safeRoomId === null) {
			$this->Flash->error('Invalid room selected.');
			return $this->redirect(['controller' => 'schedulingreports', 'action' => 'byrooms', $convention_season_slug]);
		}
        $this->set('room_id', $safeRoomId);
		
		$conventionSD = $this->Conventionseasons->find()->where(['Conventionseasons.slug' => $convention_season_slug])->contain(["Conventions"])->first();
		
		$this->set('conventionSD', $conventionSD);
		$this->set('convention_slug', $conventionSD->Conventions['slug']);
		
		// to fetch scheduling data and send to template
		$schedulingD = $this->Schedulings->find()->where(['Schedulings.conventionseasons_id' => $conventionSD->id])->first();
		$this->set('schedulingD', $schedulingD);
		
		// to get school details
		$roomD = $this->Conventionrooms->find()->where(['Conventionrooms.id' => $safeRoomId])->first();
		$this->set('roomD', $roomD);
		
		$schedulingTimingsList = $this->Schedulingtimings->find()
			->where($this->schedulingSeasonScope($conventionSD))
			->andWhere(['Schedulingtimings.room_id' => $safeRoomId])
			->contain(["Events","Conventionrooms","Users","Opponentuser"])
			->order(["Schedulingtimings.sch_date_time" => "ASC"])
			->all();
		$this->set('schedulingTimingsList', $schedulingTimingsList);
	}

	/* By Sponsors */
	public function bysponsors($convention_season_slug=null) {
		$this->set('title', ADMIN_TITLE . 'Scheduling Reports By Sponsors');
		$this->viewBuilder()->setLayout('admin');
		$this->set('manageConventions', '1');
		$this->set('conventionList', '1');
		$this->set('convention_season_slug', $convention_season_slug);

		$conventionSD = $this->Conventionseasons->find()->where(['Conventionseasons.slug' => $convention_season_slug])->contain(['Conventions'])->first();
		if (!$conventionSD) {
			$this->Flash->error('Sorry, convention season not found.');
			return $this->redirect(['controller' => 'conventions', 'action' => 'index']);
		}
		$this->set('conventionSD', $conventionSD);
		$this->set('convention_slug', $conventionSD->Conventions['slug']);

		$schedulingD = $this->Schedulings->find()->where(['Schedulings.conventionseasons_id' => $conventionSD->id])->first();
		$this->set('schedulingD', $schedulingD);

		$registeredSponsorRows = $this->Conventionregistrationteachers->find()->select(['teacher_id'])->where([
			'Conventionregistrationteachers.convention_id' => $conventionSD->convention_id,
			'Conventionregistrationteachers.season_id' => $conventionSD->season_id,
			'Conventionregistrationteachers.season_year' => $conventionSD->season_year,
			'Conventionregistrationteachers.status' => 1,
		])->all();

		$registeredSponsorIds = [];
		foreach ($registeredSponsorRows as $row) {
			if ((int)$row->teacher_id > 0) {
				$registeredSponsorIds[] = (int)$row->teacher_id;
			}
		}
		$registeredSponsorIds = array_values(array_unique($registeredSponsorIds));

		$assignedSponsorRows = $this->Conventionregistrationstudents->find()->select(['teacher_parent_id'])->where([
			'Conventionregistrationstudents.convention_id' => $conventionSD->convention_id,
			'Conventionregistrationstudents.season_id' => $conventionSD->season_id,
			'Conventionregistrationstudents.season_year' => $conventionSD->season_year,
			'Conventionregistrationstudents.status' => 1,
			'Conventionregistrationstudents.student_id >' => 0,
			'Conventionregistrationstudents.teacher_parent_id >' => 0,
		])->all();
		$assignedSponsorIds = [];
		foreach ($assignedSponsorRows as $row) {
			if ((int)$row->teacher_parent_id > 0) {
				$assignedSponsorIds[] = (int)$row->teacher_parent_id;
			}
		}
		$assignedSponsorIds = array_values(array_unique($assignedSponsorIds));

		$sponsorIds = [];
		if (!empty($registeredSponsorIds) && !empty($assignedSponsorIds)) {
			$sponsorIds = array_values(array_intersect($registeredSponsorIds, $assignedSponsorIds));
		}

		$sponsorsDD = [];
		if (count($sponsorIds)) {
			$sponsors = $this->Users->find()->where(['Users.id IN' => $sponsorIds])->order(['Users.first_name' => 'ASC', 'Users.last_name' => 'ASC'])->all();
			foreach ($sponsors as $sponsor) {
				$sponsorsDD[(int)$sponsor->id] = trim((string)$sponsor->first_name.' '.(string)$sponsor->last_name);
			}
		}
		$this->set('sponsorsDD', $sponsorsDD);

		if (empty($sponsorsDD)) {
			$this->Flash->error('Sorry, no registered sponsors with assigned students were found for this convention season.');
			return $this->redirect(['controller' => 'schedulings', 'action' => 'reports', $convention_season_slug]);
		}

		if ($this->request->is('post')) {
			$sponsorId = (int)$this->request->getData('Schedulingreports.sponsor_id');
			return $this->redirect(['controller' => 'schedulingreports', 'action' => 'bysponsorsshow', $convention_season_slug, $sponsorId]);
		}
	}

	public function bysponsorsshow($convention_season_slug=null,$sponsor_id=null) {
		$this->set('title', ADMIN_TITLE . 'Scheduling Reports By Sponsors');
		$this->viewBuilder()->setLayout('admin');
		$this->set('manageConventions', '1');
		$this->set('conventionList', '1');
		$this->set('convention_season_slug', $convention_season_slug);
		$this->set('sponsor_id', $sponsor_id);

		$conventionSD = $this->Conventionseasons->find()->where(['Conventionseasons.slug' => $convention_season_slug])->contain(['Conventions'])->first();
		if (!$conventionSD) {
			$this->Flash->error('Sorry, convention season not found.');
			return $this->redirect(['controller' => 'conventions', 'action' => 'index']);
		}
		$this->set('conventionSD', $conventionSD);
		$this->set('convention_slug', $conventionSD->Conventions['slug']);

		$schedulingD = $this->Schedulings->find()->where(['Schedulings.conventionseasons_id' => $conventionSD->id])->first();
		$this->set('schedulingD', $schedulingD);

		$sponsorD = $this->Users->find()->where(['Users.id' => $sponsor_id])->first();
		$this->set('sponsorD', $sponsorD);

		$assignedStudents = $this->Conventionregistrationstudents->find()
			->select(['student_id', 'user_id'])
			->where([
				'Conventionregistrationstudents.convention_id' => $conventionSD->convention_id,
				'Conventionregistrationstudents.season_id' => $conventionSD->season_id,
				'Conventionregistrationstudents.season_year' => $conventionSD->season_year,
				'Conventionregistrationstudents.teacher_parent_id' => (int)$sponsor_id,
				'Conventionregistrationstudents.status' => 1,
				'Conventionregistrationstudents.student_id >' => 0,
			])
			->all();

		$studentIds = [];
		foreach ($assignedStudents as $assignedStudent) {
			if ((int)$assignedStudent->student_id > 0) {
				$studentIds[] = (int)$assignedStudent->student_id;
			}
		}
		$studentIds = array_values(array_unique($studentIds));

		$schedulingTimingIds = [];
		if (!empty($studentIds)) {
			$studentScheduleRows = $this->Schedulingtimings->find()
				->select(['id'])
				->where([
					'Schedulingtimings.conventionseasons_id' => $conventionSD->id,
					'Schedulingtimings.convention_id' => $conventionSD->convention_id,
					'Schedulingtimings.season_id' => $conventionSD->season_id,
					'Schedulingtimings.season_year' => $conventionSD->season_year,
				])
				->andWhere(function ($exp) use ($studentIds) {
					return $exp->or([
						'Schedulingtimings.user_id IN' => $studentIds,
						'Schedulingtimings.user_id_opponent IN' => $studentIds,
					]);
				})
				->all();
			foreach ($studentScheduleRows as $scheduleRow) {
				$schedulingTimingIds[] = (int)$scheduleRow->id;
			}

			$groupRows = $this->Crstudentevents->find()
				->select(['student_id', 'user_id', 'event_id', 'event_id_number', 'group_name'])
				->where([
					'Crstudentevents.conventionseason_id' => $conventionSD->id,
					'Crstudentevents.convention_id' => $conventionSD->convention_id,
					'Crstudentevents.season_id' => $conventionSD->season_id,
					'Crstudentevents.season_year' => $conventionSD->season_year,
					'Crstudentevents.student_id IN' => $studentIds,
				])
				->where(['Crstudentevents.group_name !=' => ''])
				->all();

			foreach ($groupRows as $groupRow) {
				$schoolId = (int)($groupRow->user_id ?? 0);
				$eventId = (int)($groupRow->event_id ?? 0);
				$eventIdNumber = trim((string)($groupRow->event_id_number ?? ''));
				$groupName = trim((string)($groupRow->group_name ?? ''));
				if ($schoolId <= 0 || $eventId <= 0 || $groupName === '') {
					continue;
				}

				$groupScheduleRows = $this->Schedulingtimings->find()
					->select(['id'])
					->where([
						'Schedulingtimings.conventionseasons_id' => $conventionSD->id,
						'Schedulingtimings.convention_id' => $conventionSD->convention_id,
						'Schedulingtimings.season_id' => $conventionSD->season_id,
						'Schedulingtimings.season_year' => $conventionSD->season_year,
						'Schedulingtimings.event_id' => $eventId,
						'Schedulingtimings.event_id_number' => $eventIdNumber,
						'Schedulingtimings.group_name' => $groupName,
					])
					->andWhere(function ($exp) use ($schoolId) {
						return $exp->or([
							'Schedulingtimings.user_id' => $schoolId,
							'Schedulingtimings.user_id_opponent' => $schoolId,
						]);
					})
					->all();

				foreach ($groupScheduleRows as $groupScheduleRow) {
					$schedulingTimingIds[] = (int)$groupScheduleRow->id;
				}
			}
		}

		$schedulingTimingIds = array_values(array_unique(array_filter($schedulingTimingIds)));
		$schedulingTimingsList = [];
		if (!empty($schedulingTimingIds)) {
			$schedulingTimingsList = $this->Schedulingtimings->find()
				->where(['Schedulingtimings.id IN' => $schedulingTimingIds])
				->contain(['Events','Conventionrooms','Users','Opponentuser'])
				->order(['Schedulingtimings.sch_date_time' => 'ASC'])
				->all();
		}
		$this->set('schedulingTimingsList', $schedulingTimingsList);
	}

	public function bysponsorsshowprint($convention_season_slug=null,$sponsor_id=null) {
		$this->viewBuilder()->setLayout('print_reports');
		$this->set('convention_season_slug', $convention_season_slug);
		$this->set('sponsor_id', $sponsor_id);

		$conventionSD = $this->Conventionseasons->find()->where(['Conventionseasons.slug' => $convention_season_slug])->contain(['Conventions'])->first();
		if (!$conventionSD) {
			return $this->redirect(['controller' => 'conventions', 'action' => 'index']);
		}
		$this->set('conventionSD', $conventionSD);
		$this->set('convention_slug', $conventionSD->Conventions['slug']);

		$schedulingD = $this->Schedulings->find()->where(['Schedulings.conventionseasons_id' => $conventionSD->id])->first();
		$this->set('schedulingD', $schedulingD);

		$sponsorD = $this->Users->find()->where(['Users.id' => $sponsor_id])->first();
		$this->set('sponsorD', $sponsorD);

		$assignedStudents = $this->Conventionregistrationstudents->find()
			->select(['student_id', 'user_id'])
			->where([
				'Conventionregistrationstudents.convention_id' => $conventionSD->convention_id,
				'Conventionregistrationstudents.season_id' => $conventionSD->season_id,
				'Conventionregistrationstudents.season_year' => $conventionSD->season_year,
				'Conventionregistrationstudents.teacher_parent_id' => (int)$sponsor_id,
				'Conventionregistrationstudents.status' => 1,
				'Conventionregistrationstudents.student_id >' => 0,
			])
			->all();

		$studentIds = [];
		foreach ($assignedStudents as $assignedStudent) {
			if ((int)$assignedStudent->student_id > 0) {
				$studentIds[] = (int)$assignedStudent->student_id;
			}
		}
		$studentIds = array_values(array_unique($studentIds));

		$schedulingTimingIds = [];
		if (!empty($studentIds)) {
			$studentScheduleRows = $this->Schedulingtimings->find()
				->select(['id'])
				->where([
					'Schedulingtimings.conventionseasons_id' => $conventionSD->id,
					'Schedulingtimings.convention_id' => $conventionSD->convention_id,
					'Schedulingtimings.season_id' => $conventionSD->season_id,
					'Schedulingtimings.season_year' => $conventionSD->season_year,
				])
				->andWhere(function ($exp) use ($studentIds) {
					return $exp->or([
						'Schedulingtimings.user_id IN' => $studentIds,
						'Schedulingtimings.user_id_opponent IN' => $studentIds,
					]);
				})
				->all();
			foreach ($studentScheduleRows as $scheduleRow) {
				$schedulingTimingIds[] = (int)$scheduleRow->id;
			}

			$groupRows = $this->Crstudentevents->find()
				->select(['student_id', 'user_id', 'event_id', 'event_id_number', 'group_name'])
				->where([
					'Crstudentevents.conventionseason_id' => $conventionSD->id,
					'Crstudentevents.convention_id' => $conventionSD->convention_id,
					'Crstudentevents.season_id' => $conventionSD->season_id,
					'Crstudentevents.season_year' => $conventionSD->season_year,
					'Crstudentevents.student_id IN' => $studentIds,
				])
				->where(['Crstudentevents.group_name !=' => ''])
				->all();

			foreach ($groupRows as $groupRow) {
				$schoolId = (int)($groupRow->user_id ?? 0);
				$eventId = (int)($groupRow->event_id ?? 0);
				$eventIdNumber = trim((string)($groupRow->event_id_number ?? ''));
				$groupName = trim((string)($groupRow->group_name ?? ''));
				if ($schoolId <= 0 || $eventId <= 0 || $groupName === '') {
					continue;
				}
				$groupScheduleRows = $this->Schedulingtimings->find()
					->select(['id'])
					->where([
						'Schedulingtimings.conventionseasons_id' => $conventionSD->id,
						'Schedulingtimings.convention_id' => $conventionSD->convention_id,
						'Schedulingtimings.season_id' => $conventionSD->season_id,
						'Schedulingtimings.season_year' => $conventionSD->season_year,
						'Schedulingtimings.event_id' => $eventId,
						'Schedulingtimings.event_id_number' => $eventIdNumber,
						'Schedulingtimings.group_name' => $groupName,
					])
					->andWhere(function ($exp) use ($schoolId) {
						return $exp->or([
							'Schedulingtimings.user_id' => $schoolId,
							'Schedulingtimings.user_id_opponent' => $schoolId,
						]);
					})
					->all();
				foreach ($groupScheduleRows as $groupScheduleRow) {
					$schedulingTimingIds[] = (int)$groupScheduleRow->id;
				}
			}
		}

		$schedulingTimingIds = array_values(array_unique(array_filter($schedulingTimingIds)));
		$schedulingTimingsList = [];
		if (!empty($schedulingTimingIds)) {
			$schedulingTimingsList = $this->Schedulingtimings->find()
				->where(['Schedulingtimings.id IN' => $schedulingTimingIds])
				->contain(['Events','Conventionrooms','Users','Opponentuser'])
				->order(['Schedulingtimings.sch_date_time' => 'ASC'])
				->all();
		}
		$this->set('schedulingTimingsList', $schedulingTimingsList);
	}

	/* Print All Sponsors */
	public function bysponsorsallprint($convention_season_slug=null) {
		$this->viewBuilder()->setLayout('print_reports');
		$this->set('convention_season_slug', $convention_season_slug);

		$conventionSD = $this->Conventionseasons->find()->where(['Conventionseasons.slug' => $convention_season_slug])->contain(['Conventions'])->first();
		if (!$conventionSD) {
			return $this->redirect(['controller' => 'conventions', 'action' => 'index']);
		}
		$this->set('conventionSD', $conventionSD);

		// Get all sponsor IDs with assigned students
		$assignedSponsorRows = $this->Conventionregistrationstudents->find()
			->select(['teacher_parent_id'])
			->where([
				'Conventionregistrationstudents.convention_id' => $conventionSD->convention_id,
				'Conventionregistrationstudents.season_id' => $conventionSD->season_id,
				'Conventionregistrationstudents.season_year' => $conventionSD->season_year,
				'Conventionregistrationstudents.status' => 1,
				'Conventionregistrationstudents.student_id >' => 0,
				'Conventionregistrationstudents.teacher_parent_id >' => 0,
			])->all();
		$sponsorIds = array_values(array_unique(array_filter(array_map(fn($r) => (int)$r->teacher_parent_id, iterator_to_array($assignedSponsorRows)))));

		// For each sponsor, build their scheduling data
		$allSponsorsData = [];
		if (!empty($sponsorIds)) {
			// Order sponsors by their registered school name, then by sponsor name
			$sponsorSchoolRows = $this->Conventionregistrationstudents->find()
				->select([
					'teacher_parent_id' => 'Conventionregistrationstudents.teacher_parent_id',
					'school_name' => 'MIN(Users.first_name)',
				])
				->innerJoin(['Users' => 'users'], ['Users.id = Conventionregistrationstudents.user_id'])
				->where([
					'Conventionregistrationstudents.teacher_parent_id IN' => $sponsorIds,
					'Conventionregistrationstudents.convention_id' => $conventionSD->convention_id,
					'Conventionregistrationstudents.season_year' => $conventionSD->season_year,
					'Conventionregistrationstudents.status' => 1,
					'Conventionregistrationstudents.student_id >' => 0,
				])
				->group(['Conventionregistrationstudents.teacher_parent_id'])
				->order(['school_name' => 'ASC'])
				->enableHydration(false)
				->toArray();
			$orderedSponsorIds = array_column($sponsorSchoolRows, 'teacher_parent_id');
			// Any sponsors not in the result go at the end
			foreach ($sponsorIds as $sid) {
				if (!in_array((string)$sid, array_map('strval', $orderedSponsorIds))) {
					$orderedSponsorIds[] = $sid;
				}
			}

			$sponsorMap = [];
			$sponsors = $this->Users->find()->where(['Users.id IN' => $sponsorIds])->all();
			foreach ($sponsors as $s) { $sponsorMap[(int)$s->id] = $s; }

			foreach ($orderedSponsorIds as $sid) {
				$sid = (int)$sid;
				$sponsorD = $sponsorMap[$sid] ?? null;
				if (!$sponsorD) continue;
				$assignedStudents = $this->Conventionregistrationstudents->find()
					->select(['student_id', 'user_id'])
					->where(['Conventionregistrationstudents.convention_id' => $conventionSD->convention_id, 'Conventionregistrationstudents.season_id' => $conventionSD->season_id, 'Conventionregistrationstudents.season_year' => $conventionSD->season_year, 'Conventionregistrationstudents.teacher_parent_id' => $sid, 'Conventionregistrationstudents.status' => 1, 'Conventionregistrationstudents.student_id >' => 0])->all();
				$studentIds = array_values(array_unique(array_filter(array_map(fn($r) => (int)$r->student_id, iterator_to_array($assignedStudents)))));
				if (empty($studentIds)) continue;

				$schedulingTimingIds = [];
				$studentScheduleRows = $this->Schedulingtimings->find()->select(['id'])->where(['Schedulingtimings.conventionseasons_id' => $conventionSD->id, 'Schedulingtimings.convention_id' => $conventionSD->convention_id, 'Schedulingtimings.season_id' => $conventionSD->season_id, 'Schedulingtimings.season_year' => $conventionSD->season_year])
					->andWhere(function ($exp) use ($studentIds) { return $exp->or(['Schedulingtimings.user_id IN' => $studentIds, 'Schedulingtimings.user_id_opponent IN' => $studentIds]); })->all();
				foreach ($studentScheduleRows as $r) { $schedulingTimingIds[] = (int)$r->id; }

				$groupRows = $this->Crstudentevents->find()->select(['student_id','user_id','event_id','event_id_number','group_name'])->where(['Crstudentevents.conventionseason_id' => $conventionSD->id, 'Crstudentevents.convention_id' => $conventionSD->convention_id, 'Crstudentevents.season_id' => $conventionSD->season_id, 'Crstudentevents.season_year' => $conventionSD->season_year, 'Crstudentevents.student_id IN' => $studentIds, 'Crstudentevents.group_name !=' => ''])->all();
				foreach ($groupRows as $gr) {
					$schoolId = (int)($gr->user_id ?? 0); $eventId = (int)($gr->event_id ?? 0); $eventIdNumber = trim((string)($gr->event_id_number ?? '')); $groupName = trim((string)($gr->group_name ?? ''));
					if ($schoolId <= 0 || $eventId <= 0 || $groupName === '') continue;
					$gRows = $this->Schedulingtimings->find()->select(['id'])->where(['Schedulingtimings.conventionseasons_id' => $conventionSD->id, 'Schedulingtimings.convention_id' => $conventionSD->convention_id, 'Schedulingtimings.season_id' => $conventionSD->season_id, 'Schedulingtimings.season_year' => $conventionSD->season_year, 'Schedulingtimings.event_id' => $eventId, 'Schedulingtimings.event_id_number' => $eventIdNumber, 'Schedulingtimings.group_name' => $groupName])
						->andWhere(function ($exp) use ($schoolId) { return $exp->or(['Schedulingtimings.user_id' => $schoolId, 'Schedulingtimings.user_id_opponent' => $schoolId]); })->all();
					foreach ($gRows as $r) { $schedulingTimingIds[] = (int)$r->id; }
				}

				$schedulingTimingIds = array_values(array_unique(array_filter($schedulingTimingIds)));
				$schedulingTimingsList = [];
				if (!empty($schedulingTimingIds)) {
					$schedulingTimingsList = $this->Schedulingtimings->find()->where(['Schedulingtimings.id IN' => $schedulingTimingIds])->contain(['Events','Conventionrooms','Users','Opponentuser'])->order(['Schedulingtimings.sch_date_time' => 'ASC'])->all();
				}
				$allSponsorsData[] = ['sponsorD' => $sponsorD, 'sponsor_id' => $sid, 'schedulingTimingsList' => $schedulingTimingsList];
			}
		}
		$this->set('allSponsorsData', $allSponsorsData);
	}

	/* Small Program */
    public function smallprogram($convention_season_slug=null) {
        $this->set('title', ADMIN_TITLE . 'Small Program');
        $this->viewBuilder()->setLayout('admin');

        $this->set('manageConventions', '1');
        $this->set('conventionList', '1');
        $this->set('convention_season_slug', $convention_season_slug);

        $conventionSD = $this->Conventionseasons->find()->where(['Conventionseasons.slug' => $convention_season_slug])->contain(["Conventions"])->first();
        if (!$conventionSD) {
            $this->Flash->error('Sorry, convention season not found.');
            return $this->redirect(['controller' => 'conventions', 'action' => 'index']);
        }

        $this->set('conventionSD', $conventionSD);
        $this->set('convention_slug', $conventionSD->Conventions['slug']);

        $schedulingD = $this->Schedulings->find()->where(['Schedulings.conventionseasons_id' => $conventionSD->id])->first();
        $this->set('schedulingD', $schedulingD);

        if ($this->request->is(['post', 'put'])) {
            $postedNotes = (array)$this->request->getData('Smallprogramnotes');
            if ($this->saveSmallProgramNotes($conventionSD->id, $postedNotes)) {
                $this->Flash->success('Small Program notes saved.');
            } else {
                $this->Flash->error('Small Program notes table is unavailable in this environment.');
            }
            return $this->redirect(['controller' => 'schedulingreports', 'action' => 'smallprogram', $convention_season_slug]);
        }

        $smallProgramNotes = $this->getSmallProgramNotes($conventionSD, $schedulingD);
        $this->set('smallProgramNotes', $smallProgramNotes);

		$programData = $this->buildSmallProgramData($conventionSD, $schedulingD, $smallProgramNotes);
        $this->set('programDays', $programData['programDays']);
        $this->set('programDateRangeLabel', $programData['programDateRangeLabel']);
		$this->set('smallProgramDayOptions', $this->getSmallProgramDayOptions($programData['programDays']));
		$this->set('smallProgramEditable', true);
    }
	public function smallprogramprint($convention_season_slug=null) {
		$this->viewBuilder()->setLayout('print_reports');
		$this->set('conventionList', '1');
		$this->set('convention_season_slug', $convention_season_slug);

		$conventionSD = $this->Conventionseasons->find()->where(['Conventionseasons.slug' => $convention_season_slug])->contain(["Conventions"])->first();
		if (!$conventionSD) {
			$this->Flash->error('Sorry, convention season not found.');
			return $this->redirect(['controller' => 'conventions', 'action' => 'index']);
		}

		$this->set('conventionSD', $conventionSD);
		$this->set('convention_slug', $conventionSD->Conventions['slug']);

		$schedulingD = $this->Schedulings->find()->where(['Schedulings.conventionseasons_id' => $conventionSD->id])->first();
		$this->set('schedulingD', $schedulingD);
		$this->set('smallProgramNotes', $this->getSmallProgramNotes($conventionSD, $schedulingD));

		$programData = $this->buildSmallProgramData($conventionSD, $schedulingD, $this->getSmallProgramNotes($conventionSD, $schedulingD));
		$this->set('programDays', $programData['programDays']);
		$this->set('programDateRangeLabel', $programData['programDateRangeLabel']);
		$this->set('smallProgramEditable', false);
	}

	private function buildSmallProgramData($conventionSD, $schedulingD = null, array $smallProgramNotes = array()) {
		$lunchStart = '';
		$lunchEnd = '';
		if ($schedulingD && !empty($schedulingD->lunch_time_start)) {
			$lunchStart = date('H:i:s', strtotime((string)$schedulingD->lunch_time_start));
		}
		if ($schedulingD && !empty($schedulingD->lunch_time_end)) {
			$lunchEnd = date('H:i:s', strtotime((string)$schedulingD->lunch_time_end));
		}

		$schedulingTimingsList = $this->Schedulingtimings->find()
			->where($this->schedulingSeasonScope($conventionSD))
			->contain(["Events","Conventionrooms","Users","Opponentuser"])
			->order([
				"Schedulingtimings.sch_date_time" => "ASC",
				"Schedulingtimings.start_time" => "ASC",
				"Schedulingtimings.finish_time" => "ASC",
				"Schedulingtimings.room_id" => "ASC",
				"Schedulingtimings.id" => "ASC",
			])
			->all();

		$programDays = array();
		$minDate = null;
		$maxDate = null;

		foreach ($schedulingTimingsList as $row) {
			$startRaw = '';
			if (!empty($row->start_time)) {
				$startRaw = date('H:i:s', strtotime((string)$row->start_time));
			}
			if ($startRaw === '') {
				continue;
			}

			$dayLabel = trim((string)$row->day);
			$schDateRaw = (string)$row->sch_date_time;
			$sortDate = '';
			$dateLabel = '';

			if ($schDateRaw !== '' && $schDateRaw !== '0000-00-00 00:00:00') {
				$ts = strtotime($schDateRaw);
				if ($ts) {
					$sortDate = date('Y-m-d', $ts);
					$dateLabel = date('l jS F, Y', $ts);
					if ($dayLabel === '') {
						$dayLabel = date('l', $ts);
					}
					if ($minDate === null || $sortDate < $minDate) {
						$minDate = $sortDate;
					}
					if ($maxDate === null || $sortDate > $maxDate) {
						$maxDate = $sortDate;
					}
				}
			}

			if ($dayLabel === '') {
				$dayLabel = 'Schedule';
			}

			$dayKey = ($sortDate !== '' ? $sortDate : strtolower($dayLabel));
			if (!isset($programDays[$dayKey])) {
				$programDays[$dayKey] = array(
					'dayLabel' => $dayLabel,
					'dateLabel' => $dateLabel,
					'sortDate' => $sortDate,
					'sessions' => array(),
				);
			}

			$finishRaw = '';
			if (!empty($row->finish_time)) {
				$finishRaw = date('H:i:s', strtotime((string)$row->finish_time));
			}

			$sessionKey = 'day';
			$sessionTitle = 'Convention Events';
			$sessionSort = 2;
			if ($lunchStart !== '' && $lunchEnd !== '' && $startRaw < $lunchStart) {
				$sessionKey = 'morning';
				$sessionTitle = 'Convention Events';
				$sessionSort = 1;
			} elseif ($startRaw >= '18:00:00') {
				$sessionKey = 'evening';
				$sessionTitle = 'Evening Program';
				$sessionSort = 3;
			} elseif ($lunchEnd !== '' && $startRaw >= $lunchEnd) {
				$sessionKey = 'afternoon';
				$sessionTitle = 'Convention Events';
				$sessionSort = 2;
			}

			if (!isset($programDays[$dayKey]['sessions'][$sessionKey])) {
				$programDays[$dayKey]['sessions'][$sessionKey] = array(
					'key' => $sessionKey,
					'title' => $sessionTitle,
					'sortOrder' => $sessionSort,
					'startRaw' => $startRaw,
					'finishRaw' => $finishRaw,
					'rooms' => array(),
				);
			}
			if ($startRaw < $programDays[$dayKey]['sessions'][$sessionKey]['startRaw']) {
				$programDays[$dayKey]['sessions'][$sessionKey]['startRaw'] = $startRaw;
			}
			if ($finishRaw !== '' && ($programDays[$dayKey]['sessions'][$sessionKey]['finishRaw'] === '' || $finishRaw > $programDays[$dayKey]['sessions'][$sessionKey]['finishRaw'])) {
				$programDays[$dayKey]['sessions'][$sessionKey]['finishRaw'] = $finishRaw;
			}

			$roomName = $this->normalizeSmallProgramRoomName((string)($row->Conventionrooms['room_name'] ?? ''));
			if (!isset($programDays[$dayKey]['sessions'][$sessionKey]['rooms'][$roomName])) {
				$programDays[$dayKey]['sessions'][$sessionKey]['rooms'][$roomName] = array();
			}

			$eventName = trim((string)($row->Events['event_name'] ?? 'Untitled Event'));
			if ($eventName === '') {
				$eventName = 'Untitled Event';
			}

			$eventLine = $this->normalizeSmallProgramEventLine($eventName);

			$programDays[$dayKey]['sessions'][$sessionKey]['rooms'][$roomName][$eventLine] = 1;
		}

		if (count($programDays)) {
			ksort($programDays);
			foreach ($programDays as $dayKey => $dayData) {
				$sessionList = array_values($dayData['sessions']);
				usort($sessionList, function($a, $b) {
					if ((int)$a['sortOrder'] === (int)$b['sortOrder']) {
						return strcmp((string)$a['startRaw'], (string)$b['startRaw']);
					}
					return ((int)$a['sortOrder'] < (int)$b['sortOrder']) ? -1 : 1;
				});

				$normalizedSessions = array();
				foreach ($sessionList as $sessionData) {
					$roomNames = array_keys($sessionData['rooms']);
					usort($roomNames, function($a, $b) {
						return $this->getSmallProgramRoomSortOrder($a) <=> $this->getSmallProgramRoomSortOrder($b);
					});
					$normalizedRooms = array();
					foreach ($roomNames as $rn) {
						$eventNames = array_keys($sessionData['rooms'][$rn]);
						natcasesort($eventNames);
						$normalizedRooms[$rn] = array_values($eventNames);
					}
					$sessionData['rooms'] = $normalizedRooms;
					$normalizedSessions[] = $sessionData;
				}

				$programDays[$dayKey]['sessions'] = $normalizedSessions;
			}
		}

		$programDays = $this->applySmallProgramEventOverrides($programDays, $smallProgramNotes);
		foreach ($programDays as &$dayData) {
			foreach ($dayData['sessions'] as &$sessionData) {
				foreach ($sessionData['rooms'] as &$eventNames) {
					$eventNames = $this->groupSmallProgramAgeDivisions($eventNames);
				}
				unset($eventNames);
			}
			unset($sessionData);
		}
		unset($dayData);

		$dateRangeFromSchedule = '';
		if ($minDate !== null && $maxDate !== null) {
			$dateRangeFromSchedule = date('j F', strtotime($minDate)).' - '.date('j F Y', strtotime($maxDate));
		}

		$programDateRangeLabel = $dateRangeFromSchedule;
		if ($schedulingD && !empty($schedulingD->start_date) && (int)$schedulingD->number_of_days > 0) {
			$startTs = strtotime((string)$schedulingD->start_date);
			if ($startTs) {
				$endTs = strtotime('+'.((int)$schedulingD->number_of_days - 1).' day', $startTs);
				$programDateRangeLabel = date('j F', $startTs).' - '.date('j F Y', $endTs);
			}
		}

		return array(
			'programDays' => $programDays,
			'programDateRangeLabel' => $programDateRangeLabel,
		);
	}

	private function groupSmallProgramAgeDivisions(array $eventNames): array {
		$groups = [];
		$output = [];
		foreach ($eventNames as $eventName) {
			if (!preg_match('/^(.+?)\s+(U\d+|OPEN)$/i', $eventName, $matches)
				|| !preg_match('/(?:\b(?:Duet|Trio|Quartet)|^Table Tennis\s*-\s*Doubles\s+\((?:Male|Female)\))$/i', $matches[1])) {
				$output[] = $eventName;
				continue;
			}
			$key = strtolower($matches[1]);
			if (!isset($groups[$key])) {
				$groups[$key] = ['base' => $matches[1], 'ages' => [], 'index' => count($output)];
				$output[] = '';
			}
			$groups[$key]['ages'][strtoupper($matches[2])] = true;
		}
		foreach ($groups as $group) {
			$ages = array_keys($group['ages']);
			usort($ages, static function (string $a, string $b): int {
				if ($a === 'OPEN') {
					return $b === 'OPEN' ? 0 : 1;
				}
				if ($b === 'OPEN') {
					return -1;
				}
				return (int)substr($a, 1) <=> (int)substr($b, 1);
			});
			$separator = count($ages) === 2 ? ' & ' : ', ';
			$output[$group['index']] = $group['base'].' '.implode($separator, $ages);
		}
		return $output;
	}

	private function getSmallProgramDayOptions(array $programDays): array {
		$options = array();
		foreach ($programDays as $dayData) {
			$label = trim((string)($dayData['dayLabel'] ?? ''));
			if ($label === '') {
				continue;
			}
			$options[$label] = $label;
		}
		return $options;
	}

	private function applySmallProgramEventOverrides(array $programDays, array $smallProgramNotes): array {
		$rows = $smallProgramNotes['event_overrides'] ?? array();
		if (!is_array($rows) || empty($rows)) {
			return $programDays;
		}

		foreach ($rows as $row) {
			if (!is_array($row)) {
				continue;
			}

			$dayLabel = trim((string)($row['day'] ?? ''));
			$sessionKey = strtolower(trim((string)($row['session'] ?? '')));
			$roomName = trim((string)($row['room'] ?? ''));
			$events = $row['events'] ?? array();

			if ($dayLabel === '' || $sessionKey === '' || $roomName === '') {
				continue;
			}

			$dayKeyMatched = null;
			$dayNeedle = strtolower($dayLabel);
			foreach ($programDays as $dayKey => $dayData) {
				$candidate = strtolower(trim((string)($dayData['dayLabel'] ?? '')));
				if ($candidate === $dayNeedle) {
					$dayKeyMatched = $dayKey;
					break;
				}
			}
			if ($dayKeyMatched === null) {
				continue;
			}

			$normalizedEvents = array();
			if (is_string($events)) {
				$events = preg_split('/\r\n|\r|\n/', $events);
			}
			if (is_array($events)) {
				foreach ($events as $eventLine) {
					$eventLine = trim((string)$eventLine);
					if ($eventLine !== '') {
						$normalizedEvents[] = $eventLine;
					}
				}
			}

			if (!isset($programDays[$dayKeyMatched]['sessions']) || !is_array($programDays[$dayKeyMatched]['sessions'])) {
				$programDays[$dayKeyMatched]['sessions'] = array();
			}

			$sessionIndex = null;
			foreach ($programDays[$dayKeyMatched]['sessions'] as $i => $sessionData) {
				if (strtolower((string)($sessionData['key'] ?? '')) === $sessionKey) {
					$sessionIndex = $i;
					break;
				}
			}

			if ($sessionIndex === null) {
				$programDays[$dayKeyMatched]['sessions'][] = array(
					'key' => $sessionKey,
					'title' => 'Convention Events',
					'sortOrder' => 2,
					'startRaw' => '',
					'finishRaw' => '',
					'rooms' => array(),
				);
				$sessionIndex = count($programDays[$dayKeyMatched]['sessions']) - 1;
			}

			if (!isset($programDays[$dayKeyMatched]['sessions'][$sessionIndex]['rooms']) || !is_array($programDays[$dayKeyMatched]['sessions'][$sessionIndex]['rooms'])) {
				$programDays[$dayKeyMatched]['sessions'][$sessionIndex]['rooms'] = array();
			}

			if (count($normalizedEvents) === 0) {
				unset($programDays[$dayKeyMatched]['sessions'][$sessionIndex]['rooms'][$roomName]);
				continue;
			}

			$programDays[$dayKeyMatched]['sessions'][$sessionIndex]['rooms'][$roomName] = array_values(array_unique($normalizedEvents));
		}

		foreach ($programDays as $dayKey => $dayData) {
			if (empty($dayData['sessions']) || !is_array($dayData['sessions'])) {
				continue;
			}
			foreach ($dayData['sessions'] as $idx => $sessionData) {
				$rooms = $sessionData['rooms'] ?? array();
				if (!is_array($rooms)) {
					$rooms = array();
				}
				$roomNames = array_keys($rooms);
				usort($roomNames, function($a, $b) {
					return $this->getSmallProgramRoomSortOrder($a) <=> $this->getSmallProgramRoomSortOrder($b);
				});
				$normalizedRooms = array();
				foreach ($roomNames as $roomName) {
					$eventNames = $rooms[$roomName];
					if (!is_array($eventNames)) {
						$eventNames = array((string)$eventNames);
					}
					natcasesort($eventNames);
					$normalizedRooms[$roomName] = array_values($eventNames);
				}
				$programDays[$dayKey]['sessions'][$idx]['rooms'] = $normalizedRooms;
			}
		}

		return $programDays;
	}

	private function normalizeSmallProgramRoomName($roomName) {
		$roomName = trim((string)$roomName);
		if ($roomName === '') {
			return 'Unassigned Location';
		}
		if (stripos($roomName, 'Music Room') === 0 || stripos($roomName, 'Tambourine Music Room') === 0) {
			return 'Music Room 1';
		}
		if (stripos($roomName, 'Platform Room 1') === 0) {
			return 'Platform Room 1';
		}
		if (stripos($roomName, 'Platform Room 2') === 0) {
			return 'Platform Room 2';
		}
		if (stripos($roomName, 'Platform Room 3') === 0 || stripos($roomName, 'Preaching') === 0) {
			return 'Platform Room 3';
		}
		if (stripos($roomName, 'Academics Room') === 0 || stripos($roomName, 'Checkers Board') === 0 || stripos($roomName, 'Chess Board') === 0) {
			return 'Academics';
		}
		if (stripos($roomName, 'Basketball') === 0 || stripos($roomName, 'Futsal') === 0 || stripos($roomName, 'Table Tennis') === 0 || stripos($roomName, 'Tennis Court') === 0 || stripos($roomName, 'Volley Ball') === 0) {
			return 'Sports';
		}
		if (stripos($roomName, 'Main Hall') === 0) {
			return 'Main Hall';
		}
		if (stripos($roomName, 'Master Control') === 0) {
			return 'Master Control';
		}
		return $roomName;
	}

	private function normalizeSmallProgramEventLine($eventLine) {
		$eventLine = preg_replace('/\s*\-\s*Match\s+\d+$/i', '', (string)$eventLine);
		$eventLine = preg_replace('/\s+\(Combined\)|\s+\(Instrumental\)|\s+\(Vocal\)/i', '', (string)$eventLine);
		return trim((string)$eventLine);
	}

	private function getSmallProgramRoomSortOrder($roomName) {
		$map = array(
			'Music Room 1' => 10,
			'Platform Room 1' => 20,
			'Platform Room 2' => 30,
			'Platform Room 3' => 40,
			'Academics' => 50,
			'Main Hall' => 60,
			'Master Control' => 70,
			'Sports' => 80,
		);
		if (isset($map[$roomName])) {
			return $map[$roomName];
		}
		return 1000;
	}

        private function getSmallProgramNotes($conventionSD, $schedulingD = null) {
                $defaults = $this->getDefaultSmallProgramNotes($conventionSD, $schedulingD);
                if (!$this->ensureSmallProgramNotesTable()) {
                        return $defaults;
                }
                try {
                        $existing = $this->Schedulingprogramnotes->find()
                                ->where(['Schedulingprogramnotes.conventionseasons_id' => $conventionSD->id])
                                ->first();
                } catch (\Throwable $exception) {
                        return $defaults;
                }

                if (!$existing || empty($existing->notes_json)) {
                        return $defaults;
                }

                $decoded = json_decode((string)$existing->notes_json, true);
                if (!is_array($decoded)) {
                        return $defaults;
                }

                return array_merge($defaults, $decoded);
        }

        private function saveSmallProgramNotes($conventionSeasonId, array $postedNotes) {
                if (!$this->ensureSmallProgramNotesTable()) {
                        return false;
                }
                try {
                        $record = $this->Schedulingprogramnotes->find()
                                ->where(['Schedulingprogramnotes.conventionseasons_id' => $conventionSeasonId])
                                ->first();
                } catch (\Throwable $exception) {
                        return false;
                }

                if (!$record) {
                        $record = $this->Schedulingprogramnotes->newEntity([]);
                        $record->conventionseasons_id = $conventionSeasonId;
                }

                // Rebuild intro_entries from parallel arrays intro_time[] and intro_text[]
                $introTimes = isset($postedNotes['intro_time']) && is_array($postedNotes['intro_time']) ? $postedNotes['intro_time'] : array();
                $introTexts = isset($postedNotes['intro_text']) && is_array($postedNotes['intro_text']) ? $postedNotes['intro_text'] : array();
                $introLines = array();
                foreach ($introTimes as $i => $t) {
                        $t = trim((string)$t);
                        $txt = trim((string)($introTexts[$i] ?? ''));
                        if ($t !== '' || $txt !== '') {
                                $introLines[] = $t . '|' . $txt;
                        }
                }
                $introEntriesStr = implode("\n", $introLines);

                $awardsStartTimes = isset($postedNotes['awards_time_start']) && is_array($postedNotes['awards_time_start']) ? $postedNotes['awards_time_start'] : array();
                $awardsEndTimes = isset($postedNotes['awards_time_end']) && is_array($postedNotes['awards_time_end']) ? $postedNotes['awards_time_end'] : array();
                $awardsTexts = isset($postedNotes['awards_text']) && is_array($postedNotes['awards_text']) ? $postedNotes['awards_text'] : array();
                $awardsLines = array();
                foreach ($awardsStartTimes as $i => $start) {
                        $start = trim((string)$start);
                        $end = trim((string)($awardsEndTimes[$i] ?? ''));
                        $text = trim((string)($awardsTexts[$i] ?? ''));
                        if ($start !== '' || $end !== '' || $text !== '') {
                                $awardsLines[] = $start . '|' . $end . '|' . $text;
                        }
                }
                $awardsEntriesStr = implode("\n", $awardsLines);

                $eveningDays = isset($postedNotes['evening_rally_day']) && is_array($postedNotes['evening_rally_day']) ? $postedNotes['evening_rally_day'] : array();
                $eveningStartTimes = isset($postedNotes['evening_rally_time_start']) && is_array($postedNotes['evening_rally_time_start']) ? $postedNotes['evening_rally_time_start'] : array();
                $eveningEndTimes = isset($postedNotes['evening_rally_time_end']) && is_array($postedNotes['evening_rally_time_end']) ? $postedNotes['evening_rally_time_end'] : array();
                $eveningTexts = isset($postedNotes['evening_rally_text']) && is_array($postedNotes['evening_rally_text']) ? $postedNotes['evening_rally_text'] : array();
                $eveningLines = array();
                foreach ($eveningStartTimes as $i => $start) {
                        $day = trim((string)($eveningDays[$i] ?? ''));
                        $start = trim((string)$start);
                        $end = trim((string)($eveningEndTimes[$i] ?? ''));
                        $text = trim((string)($eveningTexts[$i] ?? ''));
                        if ($day !== '' || $start !== '' || $end !== '' || $text !== '') {
                                $eveningLines[] = $day . '|' . $start . '|' . $end . '|' . $text;
                        }
                }
                $eveningEntriesStr = implode("\n", $eveningLines);

				$overrideDays = isset($postedNotes['override_day']) && is_array($postedNotes['override_day']) ? $postedNotes['override_day'] : array();
				$overrideSessions = isset($postedNotes['override_session']) && is_array($postedNotes['override_session']) ? $postedNotes['override_session'] : array();
				$overrideRooms = isset($postedNotes['override_room']) && is_array($postedNotes['override_room']) ? $postedNotes['override_room'] : array();
				$overrideEvents = isset($postedNotes['override_events']) && is_array($postedNotes['override_events']) ? $postedNotes['override_events'] : array();
				$eventOverrides = array();
				foreach ($overrideDays as $i => $dayValue) {
					$dayValue = trim((string)$dayValue);
					$sessionValue = strtolower(trim((string)($overrideSessions[$i] ?? '')));
					$roomValue = trim((string)($overrideRooms[$i] ?? ''));
					$eventsRaw = trim((string)($overrideEvents[$i] ?? ''));
					if ($dayValue === '' || $sessionValue === '' || $roomValue === '') {
						continue;
					}

					$eventLines = array();
					if ($eventsRaw !== '') {
						foreach (preg_split('/\r\n|\r|\n/', $eventsRaw) as $line) {
							$line = trim((string)$line);
							if ($line !== '') {
								$eventLines[] = $line;
							}
						}
					}

					$eventOverrides[] = array(
						'day' => $dayValue,
						'session' => $sessionValue,
						'room' => $roomValue,
						'events' => $eventLines,
					);
				}

                $payload = array(
                        'intro_day_label' => trim((string)($postedNotes['intro_day_label'] ?? '')),
                        'intro_entries' => $introEntriesStr,
                        'dinner_banner' => trim((string)($postedNotes['dinner_banner'] ?? '')),
                        'evening_rally_entries' => $eveningEntriesStr,
                        'awards_entries' => $awardsEntriesStr,
                        'awards_ceremony_time' => trim((string)($postedNotes['awards_ceremony_time'] ?? '')),
                        'evening_rally_time' => trim((string)($postedNotes['evening_rally_time'] ?? '')),
                        'evening_rally_label' => trim((string)($postedNotes['evening_rally_label'] ?? '')),
                        'offsite_note' => trim((string)($postedNotes['offsite_note'] ?? '')),
                        'footer_note' => trim((string)($postedNotes['footer_note'] ?? '')),
                        'athletics_day_label' => trim((string)($postedNotes['athletics_day_label'] ?? '')),
                        'athletics_arrive_time' => trim((string)($postedNotes['athletics_arrive_time'] ?? '')),
                        'athletics_arrive_venue' => trim((string)($postedNotes['athletics_arrive_venue'] ?? '')),
                        'athletics_begin_time' => trim((string)($postedNotes['athletics_begin_time'] ?? '')),
                        'athletics_begin_label' => trim((string)($postedNotes['athletics_begin_label'] ?? '')),
                        'athletics_order_of_events' => trim((string)($postedNotes['athletics_order_of_events'] ?? '')),
                        'athletics_important_items' => trim((string)($postedNotes['athletics_important_items'] ?? '')),
                        'athletics_offsite_note' => trim((string)($postedNotes['athletics_offsite_note'] ?? '')),
                        'athletics_banner' => trim((string)($postedNotes['athletics_banner'] ?? '')),
						'event_overrides' => $eventOverrides,
                );

                $record->notes_json = json_encode($payload);
                try {
                        return (bool)$this->Schedulingprogramnotes->save($record);
                } catch (\Throwable $exception) {
                        return false;
                }
        }
        private function ensureSmallProgramNotesTable() {
                try {
                        $connection = $this->Schedulingprogramnotes->getConnection();
                        $connection->execute("CREATE TABLE IF NOT EXISTS `schedulingprogramnotes` (\n"
                                . "  `id` int(11) NOT NULL AUTO_INCREMENT,\n"
                                . "  `conventionseasons_id` int(11) NOT NULL,\n"
                                . "  `notes_json` longtext NOT NULL,\n"
                                . "  `created` datetime DEFAULT NULL,\n"
                                . "  `modified` datetime DEFAULT NULL,\n"
                                . "  PRIMARY KEY (`id`),\n"
                                . "  UNIQUE KEY `uniq_conventionseasons_id` (`conventionseasons_id`)\n"
                                . ") ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");
                        return true;
                } catch (\Throwable $exception) {
                        return false;
                }
        }

	private function getDefaultSmallProgramNotes($conventionSD, $schedulingD = null) {
		$introDayLabel = 'Sunday';
		if ($schedulingD && !empty($schedulingD->start_date)) {
			$introTs = strtotime('-1 day', strtotime((string)$schedulingD->start_date));
			if ($introTs) {
				$introDayLabel = date('l jS F, Y', $introTs);
			}
		}

		return array(
			'intro_day_label' => $introDayLabel,
			'intro_entries' => "4:00 pm - 5:00 pm|Check in (Master Control)\n5:00 pm - 5:30 pm|Judges & Sponsors meeting (VIP Lounge)",
			'dinner_banner' => 'DINNER 5:15 pm - 6:15 pm',
                        'evening_rally_entries' => '',
                        'awards_entries' => '',
                        'awards_ceremony_time' => '9:00 am - 1:00 pm',
                        'evening_rally_time' => '6:30 pm - 8:30 pm',
			'evening_rally_label' => 'Evening Rally',
			'offsite_note' => '*Tennis offsite',
			'footer_note' => '',
			'athletics_day_label' => '',
			'athletics_arrive_time' => '',
			'athletics_arrive_venue' => '',
			'athletics_begin_time' => '',
			'athletics_begin_label' => '',
			'athletics_order_of_events' => '',
			'athletics_important_items' => '',
			'athletics_offsite_note' => '',
			'athletics_banner' => '',
			'event_overrides' => array(),
		);
	}

	/* ================================================================
	 * SPORTS / ELIMINATION DRAW
	 * Covers schedule_category 2 (individual elimination) and
	 * schedule_category 3 (team sports elimination).
	 * ================================================================ */

	public function sportsdraw($convention_season_slug = null) {
		$this->set('title', ADMIN_TITLE . 'Sports & Elimination Draw');
		$this->viewBuilder()->setLayout('admin');
		$this->set('manageConventions', '1');
		$this->set('conventionList', '1');
		$this->set('convention_season_slug', $convention_season_slug);

		$conventionSD = $this->Conventionseasons->find()->where(['Conventionseasons.slug' => $convention_season_slug])->contain(['Conventions'])->first();
		if (!$conventionSD) {
			$this->Flash->error('Convention season not found.');
			return $this->redirect(['controller' => 'conventions', 'action' => 'index']);
		}
		$this->set('conventionSD', $conventionSD);
		$this->set('convention_slug', $conventionSD->Conventions['slug']);

		$schedulingD = $this->Schedulings->find()->where(['Schedulings.conventionseasons_id' => $conventionSD->id])->first();
		$this->set('schedulingD', $schedulingD);

		// Get distinct event_ids that have elimination scheduling (cat 2 or 3)
		$timingEventRows = $this->Schedulingtimings->find()
			->select(['event_id', 'schedule_category'])
			->where([
				'Schedulingtimings.conventionseasons_id' => $conventionSD->id,
				'Schedulingtimings.schedule_category IN' => [2, 3],
			])
			->distinct(['event_id', 'schedule_category'])
			->all();

		$eventIds = [];
		$eventCategoryMap = [];
		foreach ($timingEventRows as $r) {
			$eid = (int)$r->event_id;
			if ($eid > 0) {
				$eventIds[] = $eid;
				$eventCategoryMap[$eid] = (int)$r->schedule_category;
			}
		}
		$eventIds = array_values(array_unique($eventIds));

		$eventsDD = [];
		if (count($eventIds)) {
			$evRows = $this->Events->find()
				->select(['id', 'event_name'])
				->where(['Events.id IN' => $eventIds])
				->order(['Events.event_name' => 'ASC'])
				->all();
			foreach ($evRows as $r) {
				$cat = $eventCategoryMap[(int)$r->id] ?? 0;
				$label = (string)$r->event_name . ($cat === 3 ? ' (Team)' : ' (Individual)');
				$eventsDD[(int)$r->id] = $label;
			}
		}
		$this->set('eventsDD', $eventsDD);

		if ($this->request->is('post')) {
			$eventId = (int)$this->request->getData('Schedulingreports.event_id');
			return $this->redirect(['controller' => 'schedulingreports', 'action' => 'sportsdrawshow', $convention_season_slug, $eventId]);
		}
	}

	public function sportsdrawshow($convention_season_slug = null, $event_id = null) {
		$this->set('title', ADMIN_TITLE . 'Sports & Elimination Draw');
		$this->viewBuilder()->setLayout('admin');
		$this->set('manageConventions', '1');
		$this->set('conventionList', '1');
		$this->set('convention_season_slug', $convention_season_slug);
		$this->set('event_id', $event_id);

		$conventionSD = $this->Conventionseasons->find()->where(['Conventionseasons.slug' => $convention_season_slug])->contain(['Conventions'])->first();
		if (!$conventionSD) {
			$this->Flash->error('Convention season not found.');
			return $this->redirect(['controller' => 'conventions', 'action' => 'index']);
		}
		$this->set('conventionSD', $conventionSD);
		$this->set('convention_slug', $conventionSD->Conventions['slug']);

		$schedulingD = $this->Schedulings->find()->where(['Schedulings.conventionseasons_id' => $conventionSD->id])->first();
		$this->set('schedulingD', $schedulingD);

		$drawData = $this->buildSportsDrawPayload((int)$conventionSD->id, (int)$event_id);
		$this->set('eventD', $drawData['eventD']);
		$this->set('bracketData', $drawData['bracketData']);
		$this->set('schedCat', $drawData['schedCat']);
		$this->set('teamNameMap', $drawData['teamNameMap']);
	}

	public function sportsdrawprint($convention_season_slug = null, $event_id = null) {
		$this->viewBuilder()->setLayout('print_reports');
		$this->set('conventionList', '1');
		$this->set('convention_season_slug', $convention_season_slug);
		$this->set('event_id', $event_id);

		$conventionSD = $this->Conventionseasons->find()->where(['Conventionseasons.slug' => $convention_season_slug])->contain(['Conventions'])->first();
		if (!$conventionSD) {
			return $this->redirect(['controller' => 'conventions', 'action' => 'index']);
		}
		$this->set('conventionSD', $conventionSD);
		$this->set('convention_slug', $conventionSD->Conventions['slug']);

		$schedulingD = $this->Schedulings->find()->where(['Schedulings.conventionseasons_id' => $conventionSD->id])->first();
		$this->set('schedulingD', $schedulingD);

		$drawData = $this->buildSportsDrawPayload((int)$conventionSD->id, (int)$event_id);
		$this->set('eventD', $drawData['eventD']);
		$this->set('bracketData', $drawData['bracketData']);
		$this->set('schedCat', $drawData['schedCat']);
		$this->set('teamNameMap', $drawData['teamNameMap']);
	}

	public function sportsdrawallprint($convention_season_slug = null) {
		$this->viewBuilder()->setLayout('print_reports');
		$this->set('conventionList', '1');
		$this->set('convention_season_slug', $convention_season_slug);

		$conventionSD = $this->Conventionseasons->find()->where(['Conventionseasons.slug' => $convention_season_slug])->contain(['Conventions'])->first();
		if (!$conventionSD) {
			return $this->redirect(['controller' => 'conventions', 'action' => 'index']);
		}
		$this->set('conventionSD', $conventionSD);
		$this->set('convention_slug', $conventionSD->Conventions['slug']);

		$eventIdRows = $this->Schedulingtimings->find()
			->select(['event_id'])
			->where([
				'Schedulingtimings.conventionseasons_id' => $conventionSD->id,
				'Schedulingtimings.schedule_category IN' => [2, 3],
			])
			->distinct(['event_id'])
			->order(['event_id' => 'ASC'])
			->all();

		$drawPackages = [];
		foreach ($eventIdRows as $eventIdRow) {
			$eventId = (int)$eventIdRow->event_id;
			if ($eventId <= 0) {
				continue;
			}
			$drawData = $this->buildSportsDrawPayload((int)$conventionSD->id, $eventId);
			if (!$drawData['eventD']) {
				continue;
			}
			if (empty($drawData['bracketData'])) {
				continue;
			}
			$drawPackages[] = $drawData;
		}

		$this->set('drawPackages', $drawPackages);
	}

	private function buildSportsDrawPayload(int $conventionSeasonId, int $eventId): array {
		$eventD = $this->Events->find()->where(['Events.id' => $eventId])->first();
		$timingRows = $this->Schedulingtimings->find()
			->where([
				'Schedulingtimings.conventionseasons_id' => $conventionSeasonId,
				'Schedulingtimings.event_id' => $eventId,
			])
			->contain(['Conventionrooms'])
			->order(['Schedulingtimings.round_number' => 'ASC', 'Schedulingtimings.match_number' => 'ASC'])
			->all();

		$schedCat = 0;
		$bracketData = [];
		$userIds = [];
		foreach ($timingRows as $row) {
			$round = (int)$row->round_number;
			$schedCat = (int)$row->schedule_category;
			if (!isset($bracketData[$round])) {
				$bracketData[$round] = [];
			}
			$bracketData[$round][] = $row;
			if ($schedCat === 2 || $schedCat === 3) {
				if ((int)$row->user_id > 0) {
					$userIds[] = (int)$row->user_id;
				}
				if ((int)$row->user_id_opponent > 0) {
					$userIds[] = (int)$row->user_id_opponent;
				}
			}
		}

		$teamNameMap = [];
		$userIds = array_values(array_unique($userIds));
		if ($schedCat === 3 && count($userIds)) {
			$schoolRows = $this->Users->find()->select(['id', 'first_name'])->where(['Users.id IN' => $userIds])->all();
			foreach ($schoolRows as $u) {
				$teamNameMap[(string)(int)$u->id] = (string)$u->first_name;
			}
		} elseif ($schedCat === 2 && count($userIds)) {
			$playerRows = $this->Users->find()->select(['id', 'first_name', 'last_name'])->where(['Users.id IN' => $userIds])->all();
			foreach ($playerRows as $u) {
				$teamNameMap[(string)(int)$u->id] = trim((string)$u->first_name . ' ' . (string)$u->last_name);
			}
		}

		return [
			'eventD' => $eventD,
			'bracketData' => $bracketData,
			'schedCat' => $schedCat,
			'teamNameMap' => $teamNameMap,
		];
	}



}

?>
