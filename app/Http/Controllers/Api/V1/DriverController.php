<?php

namespace App\Http\Controllers\Api\V1;

use App\Drivers\DriverProfile;
use App\Drivers\Reading\DriverPapers;
use App\Enums\DriverDocument;
use App\Http\Controllers\Controller;
use App\Http\Resources\DriverProfileResource;
use App\Models\Driver;
use App\Models\Product;
use App\Models\User;
use App\Support\Countries;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/** The signed-in driver's own file. No route takes a driver's id: there is only "me". */
class DriverController extends Controller
{
    public function __construct(private readonly DriverProfile $profile, private readonly DriverPapers $papers) {}

    public function show(Request $request): DriverProfileResource
    {
        return new DriverProfileResource($this->driver($request));
    }

    /** The lists behind the registration form. */
    public function options(): JsonResponse
    {
        return response()->json([
            'carriers' => collect(DriverProfile::carriers())->map(fn (string $name, int $id): array => ['id' => $id, 'name' => $name])->values(),
            'products' => Product::query()->published()->ordered()->with('category')->get()
                ->groupBy('category_id')
                ->map(fn (Collection $products): array => [
                    'name' => $products->first()->category->localized('name')->text,
                    'items' => $products->map(fn (Product $product): array => ['id' => $product->id, 'name' => $product->localized('name')->text])->values(),
                ])->values(),
            'countries' => collect((array) config('sarh.driver_countries'))->map(fn (string $code): array => ['code' => $code, 'name' => Countries::name($code)]),
        ]);
    }

    public function country(Request $request): DriverProfileResource
    {
        return $this->saved($request, fn (Driver $driver) => $this->profile->saveCountry($driver, $request->string('country')->toString()));
    }

    public function personal(Request $request): DriverProfileResource
    {
        return $this->saved($request, fn (Driver $driver) => $this->profile->savePersonal($driver, $request->all()));
    }

    public function truck(Request $request): DriverProfileResource
    {
        return $this->saved($request, fn (Driver $driver) => $this->profile->saveTruck($driver, $request->all()));
    }

    public function work(Request $request): DriverProfileResource
    {
        return $this->saved($request, fn (Driver $driver) => $this->profile->saveWork($driver, $request->all()));
    }

    public function document(Request $request, DriverDocument $document): DriverProfileResource
    {
        return $this->saved($request, function (Driver $driver) use ($request, $document): void {
            $this->papers->guard($driver, $document, $request->boolean('consent'));
            $this->profile->saveDocument($driver, $document, $request->file('file'));
            $this->papers->request($driver, $document);
        });
    }

    /** The driver has looked at what was read from a paper: "values" holds only what they changed. */
    public function reading(Request $request, DriverDocument $document): DriverProfileResource
    {
        abort_unless($document->isRead(), 404);

        return $this->saved($request, fn (Driver $driver) => $this->papers->confirm($driver, $document, $request->array('values')));
    }

    public function submit(Request $request): DriverProfileResource
    {
        return $this->saved($request, fn (Driver $driver) => $this->profile->submit($driver));
    }

    public function availability(Request $request): DriverProfileResource
    {
        return $this->saved($request, fn (Driver $driver) => $this->profile->setAvailability($driver, $request->boolean('available')));
    }

    public function pay(Request $request): DriverProfileResource
    {
        return $this->saved($request, fn (Driver $driver) => $this->profile->savePay($driver, $request->all()));
    }

    /** @param callable(Driver): void $save */
    private function saved(Request $request, callable $save): DriverProfileResource
    {
        $driver = $this->driver($request);
        $save($driver);

        return new DriverProfileResource($driver->refresh()->load(DriverProfile::RELATIONS));
    }

    private function driver(Request $request): Driver
    {
        /** @var User $user */
        $user = $request->user();

        return DriverProfile::for($user);
    }
}
