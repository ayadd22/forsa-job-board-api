<?php

use App\Http\Controllers\Api\AuthController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\CompanyMemberController;
use App\Http\Controllers\Api\CompanyController;
use App\Http\Controllers\Api\JobController;
use App\Models\Job;
use App\Models\Scopes\PublishedJobScope;
use App\Http\Controllers\Api\CandidateProfileController;
use App\Http\Controllers\Api\CandidateSkillController;
use App\Http\Controllers\Api\CandidateJobController;
use App\Http\Controllers\Api\ApplicationController;
use App\Http\Controllers\Api\CvController;





Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login']);

Route::middleware('auth:sanctum')->group(function () {
  Route::post('/logout', [AuthController::class, 'logout']);
  Route::get('/me', [AuthController::class, 'me']);


  Route::get('/candidate-test', function () {
    return response()->json([
      'message' => 'Candidate access granted.',
    ]);
  })->middleware('role:candidate');



  Route::get('/admin-test', function () {
    return response()->json(['message' => 'Admin access granted.',]);
  })->middleware('role:admin');


  Route::get('/companies/{company}/members', [CompanyMemberController::class, 'index']);

  Route::post('/companies/{company}/members', [CompanyMemberController::class, 'store']);


  Route::put('/companies/{company}/members/{user}', [CompanyMemberController::class, 'update']);
  Route::delete('/companies/{company}/members/{user}', [CompanyMemberController::class, 'destroy']);


  Route::post('/companies', [CompanyController::class, 'store']);
  Route::get('/companies/{company}', [CompanyController::class, 'show']);
  Route::put('/companies/{company}', [CompanyController::class, 'update']);



  Route::post('/jobs', [JobController::class, 'store']);
  Route::put('/jobs/{job}', [JobController::class, 'update']);
  Route::patch('/jobs/{job}/publish', [JobController::class, 'publish']);
  Route::patch('/jobs/{job}/close', [JobController::class, 'close']);
  Route::put('/jobs/{job}/skills', [JobController::class, 'syncSkills']);
  Route::get('/jobs', [JobController::class, 'index']);
  Route::bind('job', function (string $value) {
    return Job::withoutGlobalScope(PublishedJobScope::class)->findOrFail($value);
  });



  Route::middleware('role:candidate')->group(function () {
    Route::get('/candidate/profile', [CandidateProfileController::class, 'show']);
    Route::post('/candidate/profile', [CandidateProfileController::class, 'store']);
    Route::put('/candidate/profile', [CandidateProfileController::class, 'update']);

    Route::get('/candidate/skills', [CandidateSkillController::class, 'index']);
    Route::put('/candidate/skills', [CandidateSkillController::class, 'sync']);

    Route::get('/candidate/jobs', [CandidateJobController::class, 'index']);

    Route::post('/jobs/{job}/applications', [ApplicationController::class, 'store']);
    Route::get('/candidate/applications', [ApplicationController::class, 'index']);
    Route::patch('/candidate/applications/{application}/withdraw', [ApplicationController::class, 'withdraw']);

    Route::post('/candidate/applications/{application}/cv', [CvController::class, 'store']);
    
  });
  Route::get('/applications/{application}/cv', [CvController::class, 'download']);
  Route::patch('/applications/{application}/status', [ApplicationController::class, 'updateStatus']);
});
