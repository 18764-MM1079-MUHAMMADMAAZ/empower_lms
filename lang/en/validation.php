<?php

/*
 * What people read when a field is not right. Laravel adds its own texts for rules that are not here.
 * They end up beside the field, so they say what to do. resources/js/form-checks.js uses the same words.
 */
return [
    'required' => 'This field is required. Please enter: :attribute.',
    'email' => 'Please enter a valid email address, such as name@example.com.',
    'integer' => 'Please enter a whole number for the :attribute.',
    'numeric' => 'Please enter a number for the :attribute.',
    'boolean' => 'Please choose yes or no for the :attribute.',
    'string' => 'Please enter text for the :attribute.',
    'array' => 'Please choose the :attribute from the list.',
    'list' => 'Please choose the :attribute from the list.',
    'date_format' => 'Please enter a complete date.',
    'unique' => 'This :attribute is already used. Please choose another one.',
    'exists' => 'Please choose the :attribute from the list.',
    'in' => 'Please choose the :attribute from the list.',
    'enum' => 'Please choose the :attribute from the list.',
    'file' => 'Please choose a file.',
    'uploaded' => 'The file could not be uploaded. Please check your connection and try again.',
    'min' => [
        'string' => 'Please write at least :min characters.',
        'numeric' => 'Please enter :min or more for the :attribute.',
    ],
    'max' => [
        'string' => 'Please use at most :max characters for the :attribute.',
        'numeric' => 'Please enter :max or less for the :attribute.',
        'array' => 'Please choose at most :max :attribute.',
        'file' => 'This file is too large. Please choose a smaller one.',
    ],
    'between' => [
        'numeric' => 'Please enter a number from :min to :max for the :attribute.',
        'array' => 'Please enter :min to :max :attribute.',
    ],

    'attributes' => [
        'courses.*' => 'courses',
        'departmentId' => 'department',
        'courseId' => 'course',
        'email' => 'email address',
        'exportFile' => 'export file',
        'from' => 'first day',
        'manager' => 'person',
        'parent' => 'department',
        'people.*' => 'people',
        'ruleEffect' => 'effect of the rule',
        'trainingRole' => 'training role',
        'until' => 'last day',
        'videoUrl' => 'address of the video',
    ],
];
