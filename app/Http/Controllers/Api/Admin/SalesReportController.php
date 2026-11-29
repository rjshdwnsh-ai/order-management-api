<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\SalesReportRequest;
use App\Http\Resources\SalesReportResource;
use App\Services\SalesReportService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class SalesReportController extends Controller
{
    public function index(
        SalesReportRequest $request,
        SalesReportService $salesReportService
    ): AnonymousResourceCollection {
        $validated = $request->validated();

        $products = $salesReportService->getTopSellingProducts(
            $validated['from_date'],
            $validated['to_date']
        );

        return SalesReportResource::collection($products);
    }
}
