<?php

namespace App\Http\Controllers;

use App\Enums\Calculator\FinishFamily;
use App\Enums\Calculator\LightingType;
use App\Enums\Calculator\ObjectCondition;
use App\Enums\Calculator\ObjectType;
use App\Enums\Calculator\PriceSegment;
use App\Enums\Calculator\RenovationType;
use App\Enums\Calculator\RequestStatus;
use App\Enums\Calculator\RequestType;
use App\Enums\Calculator\RoomType;
use App\Enums\Calculator\SurfaceState;
use App\Enums\Calculator\WarmFloorType;
use App\Models\CalculatorRequest;
use App\Models\CalculatorSession;
use App\Models\CalculatorSnapshot;
use App\Models\Product;
use App\Services\Calculator\CalculatorConfig;
use App\Services\Calculator\CityRate;
use App\Services\Calculator\EstimateBuilder;
use App\Services\Calculator\EstimatePdf;
use App\Services\Calculator\Finish;
use App\Services\Calculator\MaterialFallback;
use App\Services\Calculator\QuickCalculator;
use App\Services\Calculator\RoomTypeNorm;
use App\Services\Calculator\Units;
use App\Services\Calculator\WorkRate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Backend of the renovation calculator (master spec §18).
 *
 * The quick calculator gets its six prices once and multiplies locally, so no
 * request is made per keystroke (TZ §43). The detailed calculator posts its answers
 * and gets a fully traced estimate back, because the arithmetic — dependency chains,
 * consumption norms, package counts, logistics — belongs in one place that the web
 * and any future mobile client share.
 */
class CalculatorController extends Controller
{
    public function __construct(
        private readonly CalculatorConfig $config,
        private readonly QuickCalculator $quick,
        private readonly EstimateBuilder $builder,
    ) {}

    /**
     * The quick calculator page. The matrix travels with the HTML so the first paint
     * already shows 80 m² · White Box · Standart = 36 000 AZN and never a 0 or a
     * loading flicker (TZ §16, §38).
     */
    public function page()
    {
        return archiView('pages.calculator', [
            'quick' => $this->quick->payload(),
        ]);
    }

    /** The detailed calculator page. */
    public function detailedPage(Request $request)
    {
        $prefill = [
            'area' => $request->filled('area') ? (float) $request->input('area') : null,
            'renovationType' => RenovationType::fromSlug($request->input('type'))?->value,
            'segment' => PriceSegment::fromSlug(self::scalar($request->input('segment')))?->value,
        ];

        return archiView('pages.calculator-detailed', [
            'calculatorConfig' => $this->config()->getData(true),
            'prefill' => array_filter($prefill, fn ($v) => $v !== null),
            'cartProducts' => array_map(fn (array $item) => [
                'id' => $item['product']->id,
                'name' => $item['product']->name,
                'price' => (float) $item['product']->price,
                'unit' => $item['product']->unit,
                'image' => $item['product']->mainImageUrl,
                'packageSize' => $item['product']->package_size ? (float) $item['product']->package_size : null,
                'quantity' => $item['quantity'],
            ], $this->cartItems($request)),
        ]);
    }

    /** The price matrix, limits and defaults of the quick calculator. */
    public function quickRates(): JsonResponse
    {
        return response()->json($this->quick->payload());
    }

    /**
     * Server-side quick calculation. The browser does the same arithmetic locally;
     * this exists so a share link, a CRM hand-off or a test can get the authoritative
     * number without a browser.
     */
    public function quickEstimate(Request $request): JsonResponse
    {
        $type = RenovationType::fromSlug(self::scalar($request->input('renovationType', $request->input('type'))))
            ?? $this->quick->defaultRenovationType();
        $segment = PriceSegment::fromSlug(self::scalar($request->input('segment')))
            ?? $this->quick->defaultSegment();

        $result = $this->quick->calculate($request->input('area'), $type, $segment);

        return response()->json($result + [
            'showFromPrefix' => $this->config->bool('SHOW_FROM_PREFIX', true),
            'detailedUrl' => $result['valid']
                ? $this->quick->handoffUrl($result['area'], $type, $segment)
                : null,
        ], $result['valid'] ? 200 : 422);
    }

    /**
     * Reference data for the detailed calculator: the work catalog, the classifiers
     * behind every dropdown and the limits. Everything is server-owned so a new work
     * or a new city needs no frontend release.
     */
    public function config(): JsonResponse
    {
        return response()->json([
            'calculatorVersion' => CalculatorConfig::CALCULATOR_VERSION,
            'configVersion' => $this->config->configVersion(),
            'currency' => 'AZN',
            'quick' => $this->quick->payload(),
            'works' => array_values(array_map(fn (WorkRate $rate) => [
                'workId' => $rate->workId,
                'category' => $rate->category->value,
                'name' => $rate->name(),
                'unit' => $rate->unit,
                'quantitySource' => $rate->quantitySource,
                'precisionClass' => $rate->precisionClass->value,
                // WHITE_BOX | FINISH | LAST | null — the works step marks each row and a
                // White Box estimate switches the FINISH ones off (TZ 17.11.2026 §2–§3).
                'stage' => $rate->stage,
                // The rate itself is deliberately not exposed: the "İşlər" step shows
                // no prices (master spec §10, §20) — money appears in the estimate.
            ], $this->config->workRates())),
            // The finishes are rows, not an enum: a finish the admin adds tonight is
            // a chip on the rooms step tomorrow morning. Prices are not exposed.
            'finishes' => array_values(array_map(fn (Finish $finish) => [
                'id' => $finish->finishId,
                'surface' => $finish->surface->value,
                'family' => $finish->family->value,
                'name' => $finish->name(),
                'unit' => $finish->unit,
                'isDefault' => $finish->isDefault,
                'labourStage' => $finish->labourStage,
                'materialStage' => $finish->materialStage,
                'topCoat' => $finish->topCoat,
            ], $this->config->finishes())),
            'families' => array_map(fn (FinishFamily $family) => [
                'value' => $family->value,
                'label' => __($family->labelKey()),
            ], FinishFamily::cases()),
            'materialCategories' => array_values(array_map(fn (MaterialFallback $fallback) => [
                'id' => $fallback->categoryId,
                'group' => $fallback->group,
                'name' => $fallback->name(),
                'unit' => $fallback->unit,
                'stage' => $fallback->stage,
            ], $this->config->materialFallbacks())),
            'cities' => array_values(array_map(fn (CityRate $city) => [
                'key' => $city->key,
                'name' => $city->name(),
                'isDefault' => $city->isDefault,
            ], $this->config->cities())),
            'enums' => [
                'objectTypes' => array_map(fn (ObjectType $type) => [
                    'value' => $type->value,
                    'label' => __($type->labelKey()),
                    // The room set a fresh session starts from, so step 2 is never an
                    // empty screen and a commercial object does not open with a bedroom.
                    'defaultRoomTypes' => array_map(fn (RoomType $room) => $room->value, $type->defaultRoomTypes()),
                    // One-click variants of the typical set: balcony, wardrobe (TZ №2 §46).
                    'optionalRoomTypes' => array_map(fn (RoomType $room) => $room->value, $type->optionalRoomTypes()),
                ], ObjectType::cases()),
                // SPOT / TRACK / CHANDELIER per room; AUTO (the object default) follows
                // the ceiling — spots under plasterboard / stretch, chandeliers under
                // paint (TZ №2 §43).
                'lightingTypes' => array_map(fn (LightingType $type) => [
                    'value' => $type->value,
                    'label' => __($type->labelKey()),
                ], LightingType::cases()),
                'conditions' => array_map(fn (ObjectCondition $c) => [
                    'value' => $c->value,
                    'label' => __($c->labelKey()),
                    // What the condition switches on by default; the visitor may
                    // still flip either toggle on the object step.
                    'defaultDemolition' => $c->defaultDemolition(),
                    'defaultRewiring' => $c->defaultRewiring(),
                    'defaultSurfaceState' => $c->defaultSurfaceState()->value,
                ], ObjectCondition::cases()),
                'roomTypes' => $this->roomTypePayload(),
                'surfaceStates' => $this->enumPayload(SurfaceState::cases()),
                'warmFloorTypes' => array_map(fn (WarmFloorType $t) => ['value' => $t->value], WarmFloorType::cases()),
                'segments' => array_map(fn (PriceSegment $s) => ['value' => $s->value, 'label' => __($s->labelKey())], PriceSegment::cases()),
                'levels' => [
                    ['value' => EstimateBuilder::LEVEL_FULL, 'label' => __('calculator-detailed.levels.full')],
                    ['value' => EstimateBuilder::LEVEL_WHITE_BOX, 'label' => __('calculator-detailed.levels.white_box')],
                ],
                'stages' => [
                    ['value' => EstimateBuilder::STAGE_WHITE_BOX, 'label' => __('calculator-detailed.stages.white_box')],
                    ['value' => EstimateBuilder::STAGE_FINISH, 'label' => __('calculator-detailed.stages.finish')],
                ],
            ],
            'settings' => [
                'contingencyPercent' => $this->config->float('CONTINGENCY_PERCENT', 0),
                'vatMode' => $this->config->setting('VAT_MODE', 'INCLUDED'),
                'vatPercent' => $this->config->float('VAT_PERCENT', 0),
                'areaTolerancePercent' => $this->config->float('AREA_TOLERANCE_PERCENT', 5),
                // Millimetres, like every dimension the visitor types. The `Mm`
                // suffix travels with the value so the frontend cannot mistake the
                // unit (see App\Services\Calculator\Units).
                'payloadVersion' => Units::PAYLOAD_VERSION,
                'defaultRoomHeightMm' => $this->config->float('DEFAULT_ROOM_HEIGHT_MM', 2800),
                // The object's ceiling height starts from the same admin setting (TZ §4).
                'defaultCeilingHeightMm' => $this->config->float('DEFAULT_ROOM_HEIGHT_MM', 2800),
                'contractorMarginPercent' => $this->config->float('CONTRACTOR_MARGIN_PERCENT', 0),
                'spotAreaM2' => $this->config->float('SPOT_AREA_M2', 2.7),
                // Track norms (TZ №2 §43) — the form only shows them; the server counts.
                'trackLightAreaM2' => $this->config->float('TRACK_LIGHT_AREA_M2', 1.4),
                'trackRailMPerM2' => $this->config->float('TRACK_RAIL_M_PER_M2', 0.33),
                'trackRailFeedM' => $this->config->float('TRACK_RAIL_FEED_M', 3),
                'defaultDoor' => [
                    'widthMm' => $this->config->float('DEFAULT_DOOR_WIDTH_MM', 900),
                    'heightMm' => $this->config->float('DEFAULT_DOOR_HEIGHT_MM', 2100),
                ],
                'defaultWindow' => [
                    'widthMm' => $this->config->float('DEFAULT_WINDOW_WIDTH_MM', 1500),
                    'heightMm' => $this->config->float('DEFAULT_WINDOW_HEIGHT_MM', 1400),
                ],
                'estimateValidDays' => $this->config->int('ESTIMATE_VALID_DAYS', 30),
            ],
        ]);
    }

    /** Recalculate from scratch. Stateless: nothing is written. */
    public function estimate(Request $request): JsonResponse
    {
        $inputs = $this->inputs($request);

        return response()->json($this->build($inputs, $request));
    }

    /**
     * Save the answers so a visitor can come back to them. Anonymous visitors get a
     * session too — the quick calculator collects no personal data (TZ §46) and
     * neither does this.
     */
    public function storeSession(Request $request): JsonResponse
    {
        $inputs = $this->inputs($request);
        $estimate = $this->build($inputs, $request);

        $session = CalculatorSession::create([
            'user_id' => auth()->id(),
            'anonymous_id' => auth()->check() ? null : $request->session()->getId(),
            'status' => 'DRAFT',
            'current_step' => (string) $request->input('currentStep', 'OBJECT'),
            'inputs' => $inputs,
            'totals' => $estimate['totals'],
        ]);

        return response()->json(['uuid' => $session->uuid, 'estimate' => $estimate], 201);
    }

    public function updateSession(Request $request, CalculatorSession $session): JsonResponse
    {
        $this->authorizeSession($request, $session);

        $inputs = $this->inputs($request);
        $estimate = $this->build($inputs, $request);

        $session->update([
            'inputs' => $inputs,
            'current_step' => (string) $request->input('currentStep', $session->current_step),
            'totals' => $estimate['totals'],
        ]);

        return response()->json(['uuid' => $session->uuid, 'estimate' => $estimate]);
    }

    public function showSession(Request $request, CalculatorSession $session): JsonResponse
    {
        $this->authorizeSession($request, $session);

        return response()->json([
            'uuid' => $session->uuid,
            'currentStep' => $session->current_step,
            'inputs' => $session->inputs,
            'estimate' => $this->build($session->inputs ?? [], $request),
        ]);
    }

    /**
     * Freeze the estimate. Everything that leaves the site — PDF, WhatsApp, a saved
     * estimate, a turnkey order — points at a snapshot id, so two channels can never
     * quote different sums while a rate is being edited (master spec §22).
     */
    public function storeSnapshot(Request $request, CalculatorSession $session): JsonResponse
    {
        $this->authorizeSession($request, $session);

        $snapshot = $this->freeze($session, $request);

        return response()->json([
            'uuid' => $snapshot->uuid,
            'version' => $snapshot->version,
            'totals' => $snapshot->totals,
        ], 201);
    }

    /** Recalculate once and store the result as the next immutable version. */
    private function freeze(CalculatorSession $session, Request $request): CalculatorSnapshot
    {
        $estimate = $this->build($session->inputs ?? [], $request);
        $validDays = $this->config->int('ESTIMATE_VALID_DAYS', 0);

        $snapshot = CalculatorSnapshot::create([
            'calculator_session_id' => $session->id,
            'version' => ($session->snapshots()->max('version') ?? 0) + 1,
            'inputs' => $session->inputs ?? [],
            'derived' => $estimate['derived'],
            'lines' => $estimate['lines'],
            // The PDF and the admin panel need these next to the money, and a
            // snapshot is read without recalculating anything.
            'totals' => $estimate['totals'] + [
                'level' => $estimate['level'] ?? 'FULL',
                'calcArea' => $estimate['calcArea'] ?? null,
                'pointsByNorm' => $estimate['pointsByNorm'] ?? false,
            ],
            'config_version' => $estimate['configVersion'],
            'calculator_version' => $estimate['calculatorVersion'],
            'currency' => $estimate['currency'],
            // «Valid until 26.11» means the end of that day in Baku (TZ №2 §40): the
            // day is counted on the client's calendar, then stored as UTC.
            'expires_at' => $validDays > 0
                ? now(CalculatorConfig::TIMEZONE)->addDays($validDays)->endOfDay()->utc()
                : null,
        ]);

        $session->update(['status' => 'SAVED', 'totals' => $estimate['totals']]);

        return $snapshot;
    }

    /**
     * A request raised from the finished estimate: a turnkey order, a saved estimate,
     * a PDF or a WhatsApp share. Everything Archi needs to call the client back lands
     * in the admin panel under "Kalkulyator müraciətləri".
     *
     * The snapshot is created here rather than referenced: by the time someone asks
     * for a call back, the figure they are asking about has to stop moving.
     */
    public function storeRequest(Request $request, CalculatorSession $session): JsonResponse
    {
        $this->authorizeSession($request, $session);

        $validated = $request->validate([
            'type' => ['required', Rule::enum(RequestType::class)],
            'name' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:32'],
            'email' => ['nullable', 'email', 'max:190'],
            'message' => ['nullable', 'string', 'max:2000'],
        ]);

        $type = RequestType::from($validated['type']);
        $visitorKey = auth()->check() ? 'u:'.auth()->id() : 's:'.$request->session()->getId();
        $estimateHash = $this->estimateHash($session->inputs ?? []);

        // The same visitor pressing «PDF yüklə» and then «WhatsApp» for the same
        // estimate is one request with two events, not two requests (TZ №2 §41).
        if ($existing = $this->recentRequest($visitorKey, $estimateHash)) {
            $this->recordEvent($existing, $type, $validated);

            return response()->json([
                'id' => $existing->id,
                'snapshotUuid' => $existing->snapshot?->uuid,
                'totals' => $existing->snapshot?->totals,
                'merged' => true,
            ], 200);
        }

        $snapshot = $this->freeze($session, $request);
        $estimate = $snapshot->totals;

        $calculatorRequest = CalculatorRequest::create([
            'type' => $validated['type'],
            'status' => RequestStatus::New,
            'user_id' => auth()->id(),
            'calculator_session_id' => $session->id,
            'calculator_snapshot_id' => $snapshot->id,
            'visitor_key' => $visitorKey,
            'estimate_hash' => $estimateHash,
            'events' => [['type' => $type->value, 'at' => now()->toIso8601String()]],
            'name' => $validated['name'] ?? auth()->user()?->name,
            'phone' => $validated['phone'] ?? auth()->user()?->phone,
            'email' => $validated['email'] ?? auth()->user()?->email,
            'message' => $validated['message'] ?? null,
            'total_amount' => $estimate['grandTotal'] ?? null,
            // The rooms' area — the one the estimate was calculated from (TZ §5).
            'area' => $estimate['calcArea'] ?? data_get($session->inputs, 'object.area'),
            'city_key' => data_get($session->inputs, 'object.cityKey'),
            'room_count' => count((array) data_get($session->inputs, 'rooms', [])),
        ]);

        return response()->json([
            'id' => $calculatorRequest->id,
            'snapshotUuid' => $snapshot->uuid,
            'totals' => $snapshot->totals,
        ], 201);
    }

    /** Requests are merged within this many minutes (TZ №2 §41). */
    private const REQUEST_MERGE_MINUTES = 30;

    /**
     * «The same estimate»: the same answers priced on the same configuration. A rate
     * edited in between makes it a different estimate, and a new request.
     */
    private function estimateHash(array $inputs): string
    {
        $normalise = function ($value) use (&$normalise) {
            if (! is_array($value)) {
                return $value;
            }

            if (! array_is_list($value)) {
                ksort($value);
            }

            return array_map($normalise, $value);
        };

        return sha1(json_encode($normalise(Units::upgradePayload($inputs))).'|'.$this->config->configVersion());
    }

    private function recentRequest(string $visitorKey, string $estimateHash): ?CalculatorRequest
    {
        return CalculatorRequest::query()
            ->with('snapshot')
            ->where('visitor_key', $visitorKey)
            ->where('estimate_hash', $estimateHash)
            ->where('created_at', '>=', now()->subMinutes(self::REQUEST_MERGE_MINUTES))
            ->latest('id')
            ->first();
    }

    /**
     * A repeat press becomes an event on the request. A turnkey order is the one
     * press that matters more than the ones before it: it promotes the request to a
     * call-back lead and brings the name and phone with it.
     */
    private function recordEvent(CalculatorRequest $existing, RequestType $type, array $validated): void
    {
        $events = $existing->events ?: [['type' => $existing->type->value, 'at' => $existing->created_at?->toIso8601String()]];
        $events[] = ['type' => $type->value, 'at' => now()->toIso8601String()];

        $existing->events = $events;

        if ($type->needsCallback() && ! $existing->type->needsCallback()) {
            $existing->type = $type;
            $existing->status = RequestStatus::New;
        }

        foreach (['name', 'phone', 'email', 'message'] as $field) {
            if (! empty($validated[$field])) {
                $existing->{$field} = $validated[$field];
            }
        }

        $existing->save();
    }

    /**
     * The frozen estimate as a downloadable PDF. Built from the snapshot, never from
     * a recalculation — the file a client forwards must show the sum they saw
     * (master spec §22), even if a rate was edited a minute after they clicked.
     *
     * Rendered once per snapshot and language, then served from disk; a request
     * that arrives while the file is being rendered gets 202 + Retry-After and the
     * page polls (TZ №2 §39, see EstimatePdf).
     */
    public function snapshotPdf(CalculatorSnapshot $snapshot, EstimatePdf $pdf)
    {
        $locale = app()->getLocale();

        return $pdf->download(
            "snapshot-{$snapshot->uuid}-{$locale}",
            'archi-smeta-'.$snapshot->created_at->timezone(CalculatorConfig::TIMEZONE)->format('Y-m-d').'-'.substr($snapshot->uuid, 0, 8).'.pdf',
            fn () => ['pdf.calculator-estimate', ['snapshot' => $snapshot]],
        );
    }

    /**
     * The quick calculator's «PDF yüklə» (TZ №2 §39): the same three answers and the
     * same arithmetic as the page, as a one-page file. Before this the button opened
     * the browser's print dialog, which is not a download.
     */
    public function quickPdf(Request $request, EstimatePdf $pdf)
    {
        $type = RenovationType::fromSlug(self::scalar($request->input('renovationType', $request->input('type'))))
            ?? $this->quick->defaultRenovationType();
        $segment = PriceSegment::fromSlug(self::scalar($request->input('segment')))
            ?? $this->quick->defaultSegment();

        $result = $this->quick->calculate($request->input('area'), $type, $segment);

        if (! $result['valid']) {
            return response()->json($result, 422);
        }

        $now = now(CalculatorConfig::TIMEZONE);
        $locale = app()->getLocale();
        // One page, ≈ 0.6 s: rendered for every download and never kept, so the time
        // in its header is the time of THIS download. The key only serialises
        // identical concurrent presses.
        $key = 'quick-'.sha1(json_encode([$result, $type->value, $segment->value, $this->config->configVersion()])).'-'.$locale;

        return $pdf->download(
            $key,
            'archi-qiymet-'.$now->format('Y-m-d').'.pdf',
            fn () => ['pdf.calculator-quick', [
                'result' => $result,
                'renovationType' => $type,
                'segment' => $segment,
                'generatedAt' => $now,
                'showFromPrefix' => $this->config->bool('SHOW_FROM_PREFIX', true),
            ]],
            keep: false,
        );
    }

    /** A snapshot is served exactly as it was stored — never recalculated. */
    public function showSnapshot(CalculatorSnapshot $snapshot): JsonResponse
    {
        return response()->json([
            'uuid' => $snapshot->uuid,
            'version' => $snapshot->version,
            'currency' => $snapshot->currency,
            'createdAt' => $snapshot->created_at,
            'expiresAt' => $snapshot->expires_at,
            'expired' => $snapshot->isExpired(),
            'configVersion' => $snapshot->config_version,
            'calculatorVersion' => $snapshot->calculator_version,
            'derived' => $snapshot->derived,
            'lines' => $snapshot->lines,
            'totals' => $snapshot->totals,
        ]);
    }

    private function inputs(Request $request): array
    {
        $request->validate([
            'object' => ['array'],
            // An area of 1e308 made the estimate INF and the JSON encode throw (QA 16.12.2026).
            'object.area' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'rooms' => ['array', 'max:60'],
            'works' => ['array'],
            'materials' => ['array'],
            'modules' => ['array'],
            'basket' => ['array'],
            // The basket rows are deliberately NOT validated field by field. They come
            // from the browser's own cart, which may hold anything an older version of
            // the storefront wrote — a fractional quantity, a name-only row from before
            // ids existed. Rejecting the request over one stale row would take the whole
            // estimate down; cartItems() drops what it cannot read instead.
            'basket.items' => ['array', 'max:60'],
        ]);

        // The version the CLIENT declares, not the version we wish it sent: a browser
        // running a cached older bundle still posts the old shape, and the only honest
        // thing to do with it is convert it. An absent marker means version 1.
        return Units::upgradePayload([
            'v' => (int) $request->input('v', 1),
            'object' => (array) $request->input('object', []),
            'rooms' => array_values((array) $request->input('rooms', [])),
            'works' => (array) $request->input('works', []),
            'materials' => (array) $request->input('materials', []),
            'modules' => (array) $request->input('modules', []),
            'basket' => (array) $request->input('basket', []),
        ]);
    }

    /**
     * Every recalculation funnels through here, which is why the payload upgrade sits
     * here too: a fresh request from the browser and a session saved months ago take
     * the same single path, so a 4.5 m room stored before the switch to millimetres
     * can never be re-read as 4.5 mm. The call is idempotent — inputs() has already
     * upgraded a live request, and upgrading an already-current payload is a no-op.
     */
    private function build(array $inputs, Request $request): array
    {
        $inputs = Units::upgradePayload($inputs);

        return $this->builder->build(
            $inputs,
            $this->selectedProducts($inputs),
            // The browser cart travels with the answers: a request that carries no
            // basket of its own (the «PDF yüklə» / WhatsApp / turnkey press, a session
            // re-opened later) prices the cart the session was saved with. Before this,
            // freezing a snapshot read the button's own request — which has no basket —
            // so a guest's cart rows were dropped and the PDF and the admin quoted a
            // smaller total than the screen (QA of TT №2; the bug predates it).
            $this->cartItems($request, (array) data_get($inputs, 'basket.items', [])),
        );
    }

    /**
     * Products the visitor picked for a material category. Loaded in one query, and
     * only the visible, approved ones — an estimate must not quote a product that
     * cannot be bought.
     *
     * @return array<int, Product>
     */
    private function selectedProducts(array $inputs): array
    {
        $ids = [];

        foreach ((array) ($inputs['materials'] ?? []) as $selection) {
            if (is_array($selection) && ! empty($selection['productId'])) {
                $ids[] = (int) $selection['productId'];
            }
        }

        if ($ids === []) {
            return [];
        }

        return Product::query()
            ->whereIn('id', array_unique($ids))
            ->visible()
            ->where('is_approved', true)
            ->get()
            ->keyBy('id')
            ->all();
    }

    /**
     * The visitor's own cart. Master spec §13: an item already in the cart is offered
     * to the estimate rather than silently priced as "1 piece" of something the
     * calculator never asked for.
     *
     * The storefront cart lives in the browser (localStorage "archi-cart") — that is
     * the only cart a guest has, and even a logged-in visitor's most recent adds may
     * only exist there. So the account cart and the browser cart sent with the
     * request are merged, deduplicated by product. Quantities may come from the
     * browser; prices NEVER do — every product is re-read from the catalog, so a
     * tampered localStorage entry cannot change an estimate.
     *
     * @return array<int, array{product: Product, quantity: int}>
     */
    private function cartItems(Request $request, array $savedItems = []): array
    {
        /** @var array<int, int> product id => quantity */
        $wanted = [];

        if (auth()->check()) {
            foreach (auth()->user()->cartItems()->get() as $item) {
                $wanted[(int) $item->product_id] = max(1, (int) $item->quantity);
            }
        }

        // The request's own basket wins; without one, the basket saved with the answers.
        $rows = $request->has('basket.items') ? (array) $request->input('basket.items', []) : $savedItems;

        foreach ($rows as $row) {
            if (! is_array($row) || ! is_numeric($row['productId'] ?? null)) {
                continue;
            }

            $id = (int) $row['productId'];
            $quantity = is_numeric($row['quantity'] ?? null) ? (float) $row['quantity'] : 1;

            if ($id > 0 && ! isset($wanted[$id])) {
                // Whole units only, and never zero: a cart row exists because someone
                // wanted at least one of the thing.
                $wanted[$id] = (int) min(999, max(1, ceil($quantity)));
            }
        }

        if ($wanted === []) {
            return [];
        }

        return Product::query()
            // The cart step shows a thumbnail per row; without this the images are an
            // N+1 across the whole basket.
            ->with('images')
            ->whereIn('id', array_slice(array_keys($wanted), 0, 60))
            ->visible()
            ->where('is_approved', true)
            ->get()
            ->map(fn (Product $product) => ['product' => $product, 'quantity' => $wanted[$product->id]])
            ->values()
            ->all();
    }

    /** A session belongs to its owner, or to the browser session that created it. */
    private function authorizeSession(Request $request, CalculatorSession $session): void
    {
        if ($session->user_id !== null) {
            abort_unless($session->user_id === auth()->id(), 403);

            return;
        }

        abort_unless($session->anonymous_id === $request->session()->getId(), 403);
    }

    private function enumPayload(array $cases): array
    {
        return array_map(fn ($case) => [
            'value' => $case->value,
            'label' => __($case->labelKey()),
        ], $cases);
    }

    /**
     * Room types in the admin's order, with their «Sadə» norms (admin «Otaq növləri»).
     * The defaults are the norms of an empty room; the effective counts of a real room
     * come back with every estimate (rooms[].points / fixtures).
     */
    private function roomTypePayload(): array
    {
        return array_values(array_map(function (RoomTypeNorm $norm) {
            $type = RoomType::from($norm->roomType);

            return ['label' => $norm->name() ?: __($type->labelKey())] + $norm->toConfigArray();
        }, $this->config->roomTypes()));
    }

    /** A query/body value read as a slug: an array (crafted URL) counts as absent. */
    private static function scalar(mixed $value): ?string
    {
        return is_string($value) ? $value : null;
    }
}
