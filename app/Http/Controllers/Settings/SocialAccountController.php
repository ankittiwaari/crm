<?php

namespace App\Http\Controllers\Settings;

use App\Actions\Social\ConnectSocialAccounts;
use App\Enums\SocialAccountStatus;
use App\Enums\SocialNetwork;
use App\Http\Controllers\Controller;
use App\Http\Resources\SocialAccountResource;
use App\Models\SocialAccount;
use App\Services\Social\SocialDrivers;
use App\Services\Social\SocialException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Connects your own Facebook Pages, Instagram business accounts and LinkedIn profile with OAuth.
 */
class SocialAccountController extends Controller
{
    private const string STATE_KEY = 'social_oauth_state';

    public function index(): Response
    {
        return Inertia::render('settings/social', [
            'accounts' => SocialAccountResource::collection(
                SocialAccount::query()->whereNot('status', SocialAccountStatus::Disconnected)->orderBy('provider')->orderBy('name')->get(),
            )->resolve(),
            'networks' => array_map(fn (SocialNetwork $network): array => [
                'value' => $network->value,
                'label' => $network->label(),
                'configured' => $network->isConfigured(),
                'connect_url' => route('social-accounts.redirect', $network),
                'callback_url' => route('social-accounts.callback', $network),
            ], SocialNetwork::cases()),
        ]);
    }

    /**
     * Send the browser to the network's login, remembering a random state to check on return.
     */
    public function redirect(Request $request, SocialNetwork $network, SocialDrivers $drivers): RedirectResponse
    {
        abort_unless($network->isConfigured(), 404);

        $state = Str::random(40);
        $request->session()->put(self::STATE_KEY, $state);

        return redirect()->away($drivers->connector($network)->authorizationUrl($state, route('social-accounts.callback', $network)));
    }

    public function callback(Request $request, SocialNetwork $network, SocialDrivers $drivers, ConnectSocialAccounts $connect): RedirectResponse
    {
        $expected = (string) $request->session()->pull(self::STATE_KEY);

        if ($expected === '' || ! hash_equals($expected, $request->string('state')->value())) {
            return to_route('social-accounts.index')->withErrors(['connect' => 'The login could not be verified. Please try again.']);
        }

        if ($request->filled('error') || ! $request->filled('code')) {
            return to_route('social-accounts.index')->withErrors([
                'connect' => $request->string('error_description')->value() ?: 'The login was cancelled.',
            ]);
        }

        try {
            $accounts = $connect->handle($drivers->connector($network)->connect(
                $request->string('code')->value(),
                route('social-accounts.callback', $network),
            ));
        } catch (SocialException $exception) {
            return to_route('social-accounts.index')->withErrors(['connect' => $exception->getMessage()]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => trans_choice('{1} Connected 1 account.|[2,*] Connected :count accounts.', count($accounts))]);

        return to_route('social-accounts.index');
    }

    /**
     * Forget the account's tokens. Its post history stays; connecting it again picks up where it left off.
     */
    public function destroy(SocialAccount $account): RedirectResponse
    {
        $account->update([
            'status' => SocialAccountStatus::Disconnected,
            'access_token' => null,
            'refresh_token' => null,
            'token_expires_at' => null,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':name disconnected.', ['name' => $account->name])]);

        return to_route('social-accounts.index');
    }
}
