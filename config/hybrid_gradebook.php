<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Hybrid Semester Gradebook Matrix Configuration
    |--------------------------------------------------------------------------
    |
    | Default weights aligned with the stakeholder transcript:
    |   - Class Standing: 35% (Quizzes 25%, Attendance 25%, Assignment 25%,
    |                          plus Activity 10%, Recitation 10%, Written Work 5% = 100%)
    |   - Project:        40% (Performance Task 100%)
    |   - Exam:           25% (Major Exam 100%)
    |
    | Adjust these values here once confirmed by the panel/Curriculum office
    | (e.g., if Class Standing should be 40% to match the example screenshot).
    |
    */

    'terms' => [
        'prelim' => 'PRELIM',
        'midterm' => 'MIDTERM',
        'finals' => 'FINALS',
    ],

    'default_weeks' => ['W1', 'W2', 'W3'],

    'categories' => [
        'class_standing' => [
            'label' => 'Class Standing',
            'weight' => 35.0,
            'components' => [
                'quiz' => [
                    'label' => 'Quiz',
                    'weight' => 25.0,
                    'weekly' => true,
                    'default_max' => 20.0,
                    'online_source' => 'quizzes',
                ],
                'attendance' => [
                    'label' => 'Attendance',
                    'weight' => 25.0,
                    'weekly' => false,
                    'default_max' => 100.0,
                    'online_source' => 'attendance',
                ],
                'assignment' => [
                    'label' => 'Assign',
                    'weight' => 25.0,
                    'weekly' => true,
                    'default_max' => 20.0,
                    'online_source' => 'assignments',
                ],
                'activity' => [
                    'label' => 'Activity',
                    'weight' => 10.0,
                    'weekly' => true,
                    'default_max' => 20.0,
                    'online_source' => null,
                ],
                'recitation' => [
                    'label' => 'Recitation',
                    'weight' => 10.0,
                    'weekly' => false,
                    'default_max' => 20.0,
                    'online_source' => null,
                ],
                'written_work' => [
                    'label' => 'Written Work',
                    'weight' => 5.0,
                    'weekly' => false,
                    'default_max' => 20.0,
                    'online_source' => null,
                ],
            ],
        ],
        'project' => [
            'label' => 'Project',
            'weight' => 40.0,
            'components' => [
                'performance_task' => [
                    'label' => 'Performance Task',
                    'weight' => 100.0,
                    'weekly' => false,
                    'default_max' => 100.0,
                    'online_source' => null,
                ],
            ],
        ],
        'exam' => [
            'label' => 'Exam',
            'weight' => 25.0,
            'components' => [
                'exam' => [
                    'label' => 'Exam',
                    'weight' => 100.0,
                    'weekly' => false,
                    'default_max' => 100.0,
                    'online_source' => 'exams',
                ],
            ],
        ],
    ],

];
