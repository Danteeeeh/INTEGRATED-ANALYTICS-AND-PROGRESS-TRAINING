<?php

namespace Database\Seeders;

use App\Models\AiChatbotKnowledge;
use App\Models\AiChatbotSetting;
use Illuminate\Database\Seeder;

class AiChatbotSeeder extends Seeder
{
    public function run(): void
    {
        if (! AiChatbotSetting::query()->exists()) {
            AiChatbotSetting::create([
                'bot_name' => 'LMS Study Assistant',
                'welcome_message' => AiChatbotSetting::defaultWelcomeMessage(),
                'system_prompt' => AiChatbotSetting::defaultSystemPrompt(),
                'guardrails' => AiChatbotSetting::defaultGuardrails(),
                'suggested_prompts' => AiChatbotSetting::defaultSuggestedPrompts(),
                'temperature' => 0.40,
                'max_tokens' => 900,
                'history_turns' => 10,
                'use_lms_lessons' => true,
                'use_student_notes' => true,
                'is_enabled' => true,
            ]);
        }

        $entries = [
            [
                'category' => 'academic_policy',
                'title' => 'LMS Scores vs. Official Academic Affairs (AA) Grades',
                'keywords' => 'grade, grades, official grade, final grade, academic affairs, aa, enrollment, enrolled, subject',
                'priority' => 90,
                'content' => "Scores shown in the LMS (quizzes, assignments, exams, and course progress) are learning assessment scores managed by your faculty. Official final grades, academic records, and subject enrollments are maintained by Academic Affairs (AA) and synced into the LMS. If a subject is missing or an official grade needs verification, contact Academic Affairs or your faculty adviser.",
            ],
            [
                'category' => 'lms_guide',
                'title' => 'How to Navigate Courses, Modules, Lessons, and To-Do List',
                'keywords' => 'navigate, how to use, to-do, todo, modules, lessons, courses, dashboard, submit assignment',
                'priority' => 85,
                'content' => "From your Student Dashboard, open 'My Courses' to view each enrolled subject's modules and lessons in sequence. Use the 'To-Do' menu and Calendar to track upcoming and overdue assignments, quizzes, and exams. Inside an assignment page, attach your file or enter your submission text before the due date.",
            ],
            [
                'category' => 'lms_guide',
                'title' => 'Joining Built-in Virtual Classes & Attendance',
                'keywords' => 'virtual class, meeting, join class, live class, camera, mic, attendance, online class',
                'priority' => 80,
                'content' => "Virtual classes run directly inside the LMS built-in Virtual Classroom — no third-party meeting link is required. Wait for your instructor to start the session, then click 'Join Virtual Classroom' from your course or Virtual Classes page. Ensure your browser permits microphone and camera access and join on time so your attendance is recorded.",
            ],
            [
                'category' => 'study_skills',
                'title' => 'Effective Study Plan & Quiz Preparation Routine',
                'keywords' => 'study plan, review, exam prep, quiz prep, study tips, focus, pomodoro, cramming, paano mag-aral',
                'priority' => 75,
                'content' => "Use short, focused 25-minute study blocks (Pomodoro) with 5-minute breaks instead of cramming. Start by clearing overdue tasks, then review lesson objectives, summarize key terms in your own words inside 'Train Your AI' study notes, and test yourself with practice questions without looking at notes first (active recall).",
            ],
            [
                'category' => 'academic_policy',
                'title' => 'Academic Integrity & Responsible AI Tutor Use',
                'keywords' => 'cheating, integrity, exam answer, plagiarism, ai policy, rules, exam monitoring',
                'priority' => 95,
                'content' => "Use the AI Study Assistant to understand concepts, break down difficult topics, check your study priorities, and practice with sample questions. Submitting copied work or attempting to get direct answers during graded exams violates academic integrity policies. Always write final assignment and exam answers in your own words.",
            ],
        ];

        foreach ($entries as $entry) {
            AiChatbotKnowledge::firstOrCreate(
                ['title' => $entry['title'], 'course_id' => null],
                array_merge($entry, ['is_active' => true])
            );
        }
    }
}
