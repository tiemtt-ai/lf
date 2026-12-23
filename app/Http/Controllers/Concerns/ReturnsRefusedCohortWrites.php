<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * A class page left open can save something the class or the Session no longer allows. The refusal (422) goes back to
 * that page with its reason instead of an error page; a JSON caller still gets the 422.
 */
trait ReturnsRefusedCohortWrites
{
    /** @param  array<string, mixed>  $parameters */
    public function callAction(string $method, array $parameters): mixed
    {
        try {
            return $this->{$method}(...array_values($parameters));
        } catch (HttpException $exception) {
            $request = request();
            if ($exception->getStatusCode() !== 422 || $request->expectsJson() || $request->isMethodSafe()) {
                throw $exception;
            }

            return redirect()->to(url()->previous($this->refusedWriteFallback($request)))
                ->withErrors(['lifecycle' => $exception->getMessage() ?: __('lf.LF_course_cohort_write_refused')]);
        }
    }

    /** Where the refusal goes when the browser does not say which page it came from. */
    protected function refusedWriteFallback(Request $request): string
    {
        $cohort = $request->route('cohort') ?? ($request->routeIs('*.course-cohorts.*') ? $request->route('id') : null);

        return $cohort ? route($this->cohortArea().'.show', $cohort) : route('dashboard');
    }
}
