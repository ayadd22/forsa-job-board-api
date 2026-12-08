
<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CompanyMemberController;
use App\Http\Controllers\Api\CompanyController;
use App\Http\Controllers\Api\JobController;
use App\Http\Controllers\Api\CandidateProfileController;
use App\Http\Controllers\Api\CandidateSkillController;
use App\Http\Controllers\Api\CandidateJobController;
use App\Http\Controllers\Api\ApplicationController;
use App\Http\Controllers\Api\CvController;
use App\Models\Job;
use App\Models\Scopes\PublishedJobScope;
use Illuminate\Support\Facades\Route;

// Authentication
Route::post('/register', [AuthController::class, 'register'])
  ->middleware('throttle:register');

Route::post('/login', [AuthController::class, 'login'])
  ->middleware('throttle:login');

Route::middleware('auth:sanctum')->group(function () {

  // Authenticated user
  Route::post('/logout', [AuthController::class, 'logout']);
  Route::get('/me', [AuthController::class, 'me']);

  // Role test routes
  Route::get('/candidate-test', function () {
    return response()->json([
      'message' => 'Candidate access granted.',
    ]);
  })->middleware('role:candidate');

  Route::get('/admin-test', function () {
    return response()->json([
      'message' => 'Admin access granted.',
    ]);
  })->middleware('role:admin');

  // Company management
  Route::get('/companies/{company}/members', [CompanyMemberController::class, 'index']);

  Route::post('/companies/{company}/members', [CompanyMemberController::class, 'store'])
    ->middleware('throttle:admin-operations');

  Route::put('/companies/{company}/members/{user}', [CompanyMemberController::class, 'update'])
    ->middleware('throttle:admin-operations');

  Route::delete('/companies/{company}/members/{user}', [CompanyMemberController::class, 'destroy'])
    ->middleware('throttle:admin-operations');

  Route::post('/companies', [CompanyController::class, 'store'])
    ->middleware('throttle:admin-operations');

  Route::get('/companies/{company}', [CompanyController::class, 'show']);

  Route::put('/companies/{company}', [CompanyController::class, 'update'])
    ->middleware('throttle:admin-operations');

  // Job management and search
  Route::post('/jobs', [JobController::class, 'store'])
    ->middleware('throttle:admin-operations');

  Route::put('/jobs/{job}', [JobController::class, 'update'])
    ->middleware('throttle:admin-operations');

  Route::patch('/jobs/{job}/publish', [JobController::class, 'publish'])
    ->middleware('throttle:admin-operations');

  Route::patch('/jobs/{job}/close', [JobController::class, 'close'])
    ->middleware('throttle:admin-operations');

  Route::put('/jobs/{job}/skills', [JobController::class, 'syncSkills'])
    ->middleware('throttle:admin-operations');

  Route::get('/jobs', [JobController::class, 'index'])
    ->middleware('throttle:public-search');

  Route::get('/jobs/{slug}', [JobController::class, 'show'])
    ->middleware('throttle:public-search');

  // Custom job route binding
  Route::bind('job', function (string $value) {
    return Job::withoutGlobalScope(PublishedJobScope::class)
      ->findOrFail($value);
  });

  // Candidate routes
  Route::middleware('role:candidate')->group(function () {

    // Candidate profile
    Route::get('/candidate/profile', [CandidateProfileController::class, 'show']);
    Route::post('/candidate/profile', [CandidateProfileController::class, 'store']);
    Route::put('/candidate/profile', [CandidateProfileController::class, 'update']);

    // Candidate skills
    Route::get('/candidate/skills', [CandidateSkillController::class, 'index']);
    Route::put('/candidate/skills', [CandidateSkillController::class, 'sync']);

    // Suitable jobs
    Route::get('/candidate/jobs', [CandidateJobController::class, 'index']);

    // Applications
    Route::post('/jobs/{job}/applications', [ApplicationController::class, 'store'])
      ->middleware('throttle:apply');

    Route::get('/candidate/applications', [ApplicationController::class, 'index']);

    Route::patch('/candidate/applications/{application}/withdraw', [ApplicationController::class, 'withdraw']);

    // CV upload
    Route::post('/candidate/applications/{application}/cv', [CvController::class, 'store']);
  });

  // CV download
  Route::get('/applications/{application}/cv', [CvController::class, 'download']);

  // Application status management
  Route::patch('/applications/{application}/status', [ApplicationController::class, 'updateStatus'])
    ->middleware('throttle:admin-operations');
});
