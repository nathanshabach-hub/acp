<?php
declare(strict_types=1);

namespace App\Service;

use App\Deployment\SafetyPolicy;
use Cake\Http\Client;
use DomainException;
use JsonException;
use RuntimeException;

final class DashboardAssistant
{
    public const TOPICS = ['students', 'schools', 'judges', 'registrations', 'payments', 'schedules', 'evaluations', 'results', 'overview'];
    public const STATUSES = ['all', 'pending', 'paid', 'failed', 'invoiced', 'cancelled', 'evaluated', 'unevaluated', 'placed', 'unplaced'];

    public function __construct(private Client $client, private string $apiKey)
    {
    }

    public function plan(string $question): array
    {
        $safeQuestion = self::safeQuestion($question);
        SafetyPolicy::assertIntegrationAllowed('groq');
        if (trim($this->apiKey) === '') {
            throw new RuntimeException('The dashboard assistant API key is not configured.');
        }

        // Every transmitted word comes from a fixed public vocabulary, not database records.
        $response = $this->client->post(
            'https://api.groq.com/openai/v1/chat/completions',
            json_encode([
                'model' => 'openai/gpt-oss-20b',
                'messages' => [
                    ['role' => 'system', 'content' => 'Plan a read-only convention report from privacy-filtered question words. '
                        . 'Never generate SQL. Choose unsupported for unclear requests, private_term markers, '
                        . 'names, dates, write operations, unsupported filters, money amounts, winners lists or personal details. '
                        . 'Supported: season-wide topic totals; results (placement entry counts, not students) with place 0 for all 1-6 or a single place 1-6; '
                        . 'results grouped by school or event; students by school; payments by school or status; '
                        . 'event submissions by school/event and evaluation status; schedule rows by event or placement status. '
                        . 'For evaluations, pending/missing/outstanding means unevaluated; completed means evaluated. '
                        . 'For schedules pending/unscheduled means unplaced. Payment confirmed means paid. '
                        . 'No grouping means none. Default status all, default place 0. '
                        . 'When results/places are mentioned, choose results even if schools/students/events are also mentioned. '
                        . 'First/1st=1, second/2nd=2, third/3rd=3, fourth/4th=4, fifth/5th=5, sixth/6th=6. '
                        . 'School/event grouping and submission evaluation filters are NOT additional topics. '
                        . 'Example: show submissions without evaluations by event => '
                        . '{"topic":"evaluations","groupBy":"event","place":0,"status":"unevaluated"}. '
                        . 'Example: show pending payments by school => '
                        . '{"topic":"payments","groupBy":"school","place":0,"status":"pending"}. '
                        . 'If multiple independent reports or ranks are requested, choose unsupported rather than ignore part of the question. '
                        . 'Return only the specified JSON.'],
                    ['role' => 'user', 'content' => 'Question words: ' . $safeQuestion],
                ],
                'response_format' => ['type' => 'json_schema', 'json_schema' => [
                    'name' => 'convention_report',
                    'strict' => true,
                    'schema' => [
                        'type' => 'object',
                        'properties' => [
                            'topic' => ['type' => 'string', 'enum' => [...self::TOPICS, 'unsupported']],
                            'groupBy' => ['type' => 'string', 'enum' => ['none', 'school', 'event']],
                            'place' => ['type' => 'integer', 'enum' => [0, 1, 2, 3, 4, 5, 6]],
                            'status' => ['type' => 'string', 'enum' => self::STATUSES],
                        ],
                        'required' => ['topic', 'groupBy', 'place', 'status'],
                        'additionalProperties' => false,
                    ],
                ]],
                'max_completion_tokens' => 1024,
                'temperature' => 0,
            ], JSON_THROW_ON_ERROR),
            [
                'type' => 'json',
                'headers' => ['Authorization' => 'Bearer ' . $this->apiKey],
                'timeout' => 20,
                'redirect' => false,
            ],
        );
        if ($response->getStatusCode() === 429) {
            throw new RuntimeException('Groq usage limits were reached. Please try again later.');
        }
        if ($response->getStatusCode() !== 200) {
            throw new RuntimeException('Groq could not process the question (HTTP ' . $response->getStatusCode() . ').');
        }
        try {
            $body = json_decode($response->getStringBody(), true, 32, JSON_THROW_ON_ERROR);
            $content = $body['choices'][0]['message']['content'] ?? null;
            $result = is_string($content) ? json_decode($content, true, 8, JSON_THROW_ON_ERROR) : null;
        } catch (JsonException) {
            throw new RuntimeException('Groq returned an invalid statistics response.');
        }
        if (!is_array($result)) {
            throw new RuntimeException('Groq returned an invalid report plan.');
        }

        $plan = self::validatePlan($result);
        $ranks = ['first' => 1, '1st' => 1, '1' => 1, 'second' => 2, '2nd' => 2, '2' => 2,
            'third' => 3, '3rd' => 3, '3' => 3, 'fourth' => 4, '4th' => 4, '4' => 4,
            'fifth' => 5, '5th' => 5, '5' => 5, 'sixth' => 6, '6th' => 6, '6' => 6];
        $requested = [];
        foreach (explode(' ', $safeQuestion) as $word) {
            if (isset($ranks[$word])) {
                $requested[$ranks[$word]] = true;
            }
        }
        if (count($requested) > 1 || ($requested && ($plan['topic'] !== 'results'
            || !isset($requested[$plan['place']]))) || (!$requested && $plan['place'] !== 0)) {
            throw new DomainException('Please request one placement at a time, for example "How many 1st places by school?"');
        }
        if (preg_match('/\b(?:by|per|each)\s+(school|schools|event|events)\b/', $safeQuestion, $match)
            && $plan['groupBy'] !== rtrim($match[1], 's')) {
            throw new RuntimeException('The report plan did not preserve the requested grouping.');
        }
        $statusWords = [
            'payments' => ['paid' => 'paid', 'confirmed' => 'paid', 'pending' => 'pending', 'failed' => 'failed',
                'invoiced' => 'invoiced', 'cancelled' => 'cancelled'],
            'evaluations' => ['pending' => 'unevaluated', 'missing' => 'unevaluated', 'outstanding' => 'unevaluated',
                'unevaluated' => 'unevaluated', 'evaluated' => 'evaluated', 'completed' => 'evaluated'],
            'schedules' => ['placed' => 'placed', 'unplaced' => 'unplaced', 'unscheduled' => 'unplaced',
                'pending' => 'unplaced'],
        ];
        $expectedStatuses = [];
        $filterQuestion = preg_replace('/\b(?:no|without)\s+(?:an?\s+)?evaluations?\b/', 'unevaluated', $safeQuestion);
        foreach (explode(' ', $filterQuestion) as $word) {
            if (isset($statusWords[$plan['topic']][$word])) {
                $expectedStatuses[$statusWords[$plan['topic']][$word]] = true;
            } elseif (in_array($word, ['pending', 'missing', 'outstanding', 'unevaluated', 'evaluated', 'completed',
                'placed', 'unplaced', 'unscheduled', 'paid', 'confirmed', 'failed', 'invoiced', 'cancelled'], true)) {
                throw new DomainException('That status is not supported for the requested report.');
            }
        }
        if (count($expectedStatuses) > 1 || $plan['status'] !== (array_key_first($expectedStatuses) ?? 'all')) {
            throw new RuntimeException('The report plan did not preserve the requested status. Please request one status at a time.');
        }
        return $plan;
    }

    public static function safeQuestion(string $question): string
    {
        if (trim($question) === '' || strlen($question) > 300) {
            throw new DomainException('Enter a statistics question of up to 300 characters.');
        }
        $vocabulary = explode(' ', 'a an the how many much what which who is are were was of for from in this our convention season '
            . 'please show me give tell and or have has been do does did we us total totals count counts number numbers '
            . 'all current currently still with without pending outstanding completed submitted to at about status '
            . 'student students pupil pupils children school schools homeschool homeschools judge judges '
            . 'registration registrations registered attending attendance payment payments paid unpaid fee fees '
            . 'transaction transactions money financial cancelled failed invoiced invoice invoices confirmed '
            . 'schedule schedules scheduled scheduling timetable unscheduled unplaced placed '
            . 'evaluation evaluations evaluated unevaluated judged judging submission submissions assessed missing '
            . 'overview summary summarise summarize statistics stats report reports list table breakdown break down '
            . 'by per each grouped group event events result results place places placement placements position positions '
            . 'first second third fourth fifth sixth 1st 2nd 3rd 4th 5th 6th 1 2 3 4 5 6 '
            . 'won win wins award awards awarded received get got there can could would you i want need '
            . 'not no only most highest least lowest sort sorted descending ascending ranked rank ranking '
            . 'top bottom compare comparison between over under before after today yesterday tomorrow '
            . 'delete remove update change edit email phone address name names gender male female boys girls '
            . 'amount amounts balance balances dollars percent percentage find search retrieve generate create '
            . 'produce provide display know see available account accounts');
        $words = preg_split('/[\s?,.!-]+/', strtolower(trim($question)), -1, PREG_SPLIT_NO_EMPTY);
        $safe = [];
        foreach ($words as $word) {
            $safe[] = in_array($word, $vocabulary, true) ? $word : 'private_term';
        }
        if (in_array('private_term', $safe, true)) {
            throw new DomainException('Part of this question cannot be sent safely to the AI. '
                . 'Ask without names, personal details or specific dates. For example: "How many 1st places by school?"');
        }
        if (array_intersect($safe, ['not', 'unpaid', 'top', 'bottom', 'most', 'highest', 'least', 'lowest',
            'compare', 'comparison', 'between', 'over', 'under', 'before', 'after', 'today', 'yesterday', 'tomorrow',
            'delete', 'remove', 'update', 'change', 'edit', 'email', 'phone', 'address', 'name', 'names', 'gender',
            'male', 'female', 'boys', 'girls', 'amount', 'amounts', 'balance', 'balances', 'dollars', 'percent', 'percentage'])
            || preg_match('/\b(?:no|without)\b/', preg_replace(
                '/\b(?:no|without)\s+(?:an?\s+)?evaluations?\b/',
                '',
                implode(' ', $safe),
            ))) {
            throw new DomainException('That filter or operation is not supported yet. This assistant is read-only and currently reports counts and school/event breakdowns.');
        }
        return implode(' ', $safe);
    }

    public static function validatePlan(array $plan): array
    {
        $topic = $plan['topic'] ?? null;
        $group = $plan['groupBy'] ?? null;
        $place = $plan['place'] ?? null;
        $status = $plan['status'] ?? null;
        if ($topic === 'unsupported') {
            throw new DomainException('I cannot produce that report yet. Try placement counts by school/event, '
                . 'students by school, payment counts by status, submissions without evaluations, or schedule counts.');
        }
        if (count($plan) !== 4 || array_diff(array_keys($plan), ['topic', 'groupBy', 'place', 'status'])
            || !in_array($topic, self::TOPICS, true) || !in_array($group, ['none', 'school', 'event'], true)
            || !is_int($place) || $place < 0 || $place > 6 || !in_array($status, self::STATUSES, true)) {
            throw new RuntimeException('Groq returned an invalid report plan.');
        }
        $groups = [
            'results' => ['none', 'school', 'event'], 'students' => ['none', 'school'],
            'payments' => ['none', 'school'], 'evaluations' => ['none', 'school', 'event'],
            'schedules' => ['none', 'event'],
        ];
        $statuses = [
            'payments' => ['all', 'paid', 'pending', 'invoiced', 'failed', 'cancelled'],
            'evaluations' => ['all', 'evaluated', 'unevaluated'],
            'schedules' => ['all', 'placed', 'unplaced'],
        ];
        if (!in_array($group, $groups[$topic] ?? ['none'], true)
            || !in_array($status, $statuses[$topic] ?? ['all'], true) || ($place !== 0 && $topic !== 'results')) {
            throw new DomainException('That combination of filters and grouping is not supported. Please ask for one report at a time.');
        }
        return ['topic' => $topic, 'groupBy' => $group, 'place' => $place, 'status' => $status];
    }
}
