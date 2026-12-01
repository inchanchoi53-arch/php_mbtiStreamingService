// SONORA Spotify 플레이어
// 화면과 데이터는 모두 PHP가 만들고, 이 파일은 브라우저에서만 동작하는 Spotify 재생(Web Playback SDK)만 담당합니다.
(() => {
  "use strict";

  const body = document.body;
  const config = {
    loggedIn: body.dataset.loggedIn === "1",
    loginUrl: body.dataset.loginUrl || "index.php?auth=login",
    basePath: body.dataset.basePath || "/",
    clientId: body.dataset.spotifyClientId || "",
    redirectUri: body.dataset.spotifyRedirectUri || "",
  };

  const SCOPES = [
    "streaming",
    "user-read-email",
    "user-read-private",
    "user-read-playback-state",
    "user-modify-playback-state",
  ].join(" ");

  const KEY = {
    token: "sonora_spotify_access_token",
    expiry: "sonora_spotify_expires_at",
    refresh: "sonora_spotify_refresh_token",
    scopes: "sonora_spotify_scopes",
    verifier: "sonora_spotify_code_verifier",
    oauthState: "sonora_spotify_oauth_state",
    pendingTrack: "sonora_pending_track",
    returnUrl: "sonora_return_url",
    selectedTrack: "sonora_selected_track",
    volume: "sonora_volume",
  };

  const $ = (selector) => document.querySelector(selector);
  const el = {
    connect: $("#spotify-connect-button"),
    status: $("#spotify-status"),
    play: $("#player-play"),
    playIcon: $('#player-play [data-icon="play"]'),
    pauseIcon: $('#player-play [data-icon="pause"]'),
    progress: $("#player-progress"),
    position: $("#player-position"),
    duration: $("#player-duration"),
    volume: $("#player-volume"),
    trackLink: $("#player-track-link"),
    trackArtists: $("#player-track-artists"),
    stateLabel: $("#player-state-label"),
  };

  const state = {
    accessToken: "",
    refreshToken: "",
    expiresAt: 0,
    deviceId: "",
    player: null,
    selectedTrack: null,
    loadedTrackId: "",
    isPlaying: false,
    position: 0,
    duration: 0,
    volume: 0.7,
    isSeeking: false,
    isStarting: false,
    autoPlayPending: false,
    playRequestId: 0,
    refreshTimer: 0,
    pollTimer: 0,
    statusTimer: 0,
  };

  // ------------------------------------------------------------ 화면 갱신

  function formatTime(milliseconds) {
    const seconds = Math.floor(milliseconds / 1000);
    return `${Math.floor(seconds / 60)}:${String(seconds % 60).padStart(2, "0")}`;
  }

  function setStatus(message) {
    window.clearTimeout(state.statusTimer);
    el.status.textContent = message;
    el.status.hidden = !message;
    if (message) {
      state.statusTimer = window.setTimeout(() => {
        el.status.hidden = true;
      }, 10000);
    }
  }

  function render() {
    const track = state.selectedTrack;
    el.trackLink.textContent = track ? track.trackName : "재생할 곡을 선택하세요";
    el.trackLink.href = track ? `track.php?id=${encodeURIComponent(track.trackId)}` : "#";
    el.trackArtists.textContent = track
      ? track.artists || "아티스트 정보 없음"
      : "곡 카드의 ▶ 버튼을 눌러 재생해 보세요";

    el.play.disabled = !track || state.isStarting;
    el.play.setAttribute("aria-label", state.isPlaying ? "일시정지" : "재생");
    el.playIcon.hidden = state.isPlaying;
    el.pauseIcon.hidden = !state.isPlaying;

    const position = Math.min(state.position, state.duration);
    const percent = state.duration ? (position / state.duration) * 100 : 0;
    el.progress.max = String(state.duration);
    if (!state.isSeeking) el.progress.value = String(position);
    el.progress.disabled = !state.loadedTrackId || state.duration <= 0;
    el.progress.style.background = `linear-gradient(to right, #809575 ${percent}%, #e9ebe6 ${percent}%)`;
    el.position.textContent = formatTime(position);
    el.duration.textContent = formatTime(state.duration);
    el.stateLabel.textContent = state.isPlaying ? "재생 중" : "대기 중";
    el.connect.textContent = state.accessToken ? "Spotify 연결 해제" : "Spotify 로그인";

    document.querySelectorAll("[data-play-track]").forEach((button) => {
      button.disabled = state.isStarting;
      if (!button.classList.contains("track-page-play")) return;
      const buttonTrack = parseTrack(button.dataset.playTrack);
      const isThisPlaying =
        buttonTrack && state.isPlaying && state.loadedTrackId === buttonTrack.trackId;
      button.textContent = state.isStarting ? "재생 준비 중..." : isThisPlaying ? "다시 재생" : "재생";
    });
  }

  // ------------------------------------------------------------ 저장소

  function parseTrack(json) {
    try {
      const track = JSON.parse(json || "null");
      if (track && typeof track.trackId === "string" && typeof track.trackName === "string") {
        return {
          trackId: track.trackId,
          trackName: track.trackName,
          artists: typeof track.artists === "string" ? track.artists : null,
        };
      }
    } catch (error) {
      if (!(error instanceof SyntaxError)) throw error;
    }
    return null;
  }

  function setSelectedTrack(track) {
    state.selectedTrack = track;
    if (track) sessionStorage.setItem(KEY.selectedTrack, JSON.stringify(track));
    render();
  }

  function takePendingTrack() {
    const track = parseTrack(sessionStorage.getItem(KEY.pendingTrack));
    sessionStorage.removeItem(KEY.pendingTrack);
    return track;
  }

  function getRedirectUri() {
    return config.redirectUri || `${window.location.origin}${config.basePath}`;
  }

  function saveSpotifySession(token) {
    state.accessToken = token.access_token;
    state.expiresAt = Date.now() + token.expires_in * 1000;
    sessionStorage.setItem(KEY.token, state.accessToken);
    sessionStorage.setItem(KEY.expiry, String(state.expiresAt));
    if (token.refresh_token) {
      state.refreshToken = token.refresh_token;
      sessionStorage.setItem(KEY.refresh, token.refresh_token);
    }
    sessionStorage.setItem(KEY.scopes, SCOPES);
    scheduleTokenRefresh();
    render();
  }

  function clearSpotifySession() {
    [KEY.token, KEY.expiry, KEY.refresh, KEY.scopes].forEach((key) => sessionStorage.removeItem(key));
    state.accessToken = "";
    state.refreshToken = "";
    state.expiresAt = 0;
    window.clearTimeout(state.refreshTimer);
  }

  async function requestToken(params) {
    const response = await fetch("https://accounts.spotify.com/api/token", {
      method: "POST",
      headers: { "Content-Type": "application/x-www-form-urlencoded" },
      body: new URLSearchParams({ client_id: config.clientId, ...params }),
    });
    if (!response.ok) throw new Error(`Spotify 토큰 요청 실패 (${response.status})`);
    return response.json();
  }

  function scheduleTokenRefresh() {
    window.clearTimeout(state.refreshTimer);
    if (!state.refreshToken || !state.expiresAt) return;
    state.refreshTimer = window.setTimeout(async () => {
      if (!config.clientId) return;
      try {
        saveSpotifySession(
          await requestToken({ grant_type: "refresh_token", refresh_token: state.refreshToken }),
        );
        ensurePlayer();
      } catch (error) {
        setStatus(error instanceof Error ? error.message : "Spotify 토큰 갱신에 실패했어요.");
      }
    }, Math.max(state.expiresAt - Date.now() - 60000, 0));
  }

  // ------------------------------------------------------------ Spotify 로그인 (PKCE)

  function removeOAuthParams() {
    const url = new URL(window.location.href);
    ["code", "state", "error"].forEach((name) => url.searchParams.delete(name));
    window.history.replaceState({}, "", url.pathname + url.search + url.hash);
  }

  /** Spotify 로그인에서 돌아온 경우 토큰을 받습니다. 원래 페이지로 이동하면 true */
  async function handleOAuthCallback() {
    const query = new URLSearchParams(window.location.search);
    const code = query.get("code");
    const oauthError = query.get("error");
    if (!code && !oauthError) return false;

    const verifier = sessionStorage.getItem(KEY.verifier);
    const expectedState = sessionStorage.getItem(KEY.oauthState);
    const returnUrl = sessionStorage.getItem(KEY.returnUrl);
    sessionStorage.removeItem(KEY.verifier);
    sessionStorage.removeItem(KEY.oauthState);
    sessionStorage.removeItem(KEY.returnUrl);
    removeOAuthParams();

    if (oauthError) {
      setStatus(`Spotify 로그인 실패: ${oauthError}`);
      return false;
    }
    if (!config.clientId) {
      setStatus("Spotify Client ID를 .env에 설정해 주세요.");
      return false;
    }
    if (!verifier || !expectedState || query.get("state") !== expectedState) {
      setStatus("Spotify 로그인 검증에 실패했어요. 다시 연결해 주세요.");
      return false;
    }

    try {
      saveSpotifySession(
        await requestToken({
          grant_type: "authorization_code",
          code,
          redirect_uri: getRedirectUri(),
          code_verifier: verifier,
        }),
      );
      setStatus("Spotify 로그인 완료. 플레이어를 연결하고 있어요.");
    } catch (error) {
      setStatus(error instanceof Error ? error.message : "Spotify 로그인에 실패했어요.");
      return false;
    }

    const here = window.location.pathname + window.location.search;
    if (returnUrl && returnUrl !== here) {
      window.location.replace(returnUrl);
      return true;
    }
    return false;
  }

  function restoreSpotifySession() {
    const storedToken = sessionStorage.getItem(KEY.token);
    const storedExpiry = Number(sessionStorage.getItem(KEY.expiry));
    const storedRefresh = sessionStorage.getItem(KEY.refresh) || "";
    const storedScopes = sessionStorage.getItem(KEY.scopes);

    if ((storedToken || storedRefresh) && storedScopes !== SCOPES) {
      clearSpotifySession();
      setStatus("Spotify 재생 권한이 업데이트됐어요. 다시 로그인해 주세요.");
      return;
    }
    if (storedToken && storedExpiry > Date.now()) {
      state.accessToken = storedToken;
      state.expiresAt = storedExpiry;
      state.refreshToken = storedRefresh;
    } else if (storedRefresh) {
      state.refreshToken = storedRefresh;
      state.expiresAt = storedExpiry || Date.now();
    }
    scheduleTokenRefresh();
  }

  function randomHex(byteLength) {
    return Array.from(crypto.getRandomValues(new Uint8Array(byteLength)), (byte) =>
      byte.toString(16).padStart(2, "0"),
    ).join("");
  }

  async function connectSpotify() {
    if (!config.clientId) {
      setStatus("먼저 .env에 SPOTIFY_CLIENT_ID를 설정해 주세요.");
      return;
    }
    if (!window.isSecureContext) {
      setStatus("Spotify 로그인과 재생은 HTTPS 주소에서만 사용할 수 있어요.");
      return;
    }
    try {
      const verifier = randomHex(64);
      const digest = await crypto.subtle.digest("SHA-256", new TextEncoder().encode(verifier));
      const challenge = btoa(String.fromCharCode(...new Uint8Array(digest)))
        .replace(/\+/g, "-")
        .replace(/\//g, "_")
        .replace(/=+$/, "");
      const oauthState = randomHex(16);
      sessionStorage.setItem(KEY.verifier, verifier);
      sessionStorage.setItem(KEY.oauthState, oauthState);
      sessionStorage.setItem(KEY.returnUrl, window.location.pathname + window.location.search);

      const authorizationUrl = new URL("https://accounts.spotify.com/authorize");
      authorizationUrl.search = new URLSearchParams({
        client_id: config.clientId,
        response_type: "code",
        redirect_uri: getRedirectUri(),
        code_challenge_method: "S256",
        code_challenge: challenge,
        state: oauthState,
        scope: SCOPES,
      }).toString();
      window.location.assign(authorizationUrl);
    } catch (error) {
      setStatus(error instanceof Error ? error.message : "Spotify 로그인을 시작하지 못했어요.");
    }
  }

  function disconnectSpotify() {
    if (state.player) state.player.disconnect();
    state.player = null;
    state.deviceId = "";
    state.isPlaying = false;
    state.loadedTrackId = "";
    state.position = 0;
    state.duration = 0;
    window.clearTimeout(state.pollTimer);
    clearSpotifySession();
    setStatus("Spotify 연결을 해제했어요.");
    render();
  }

  // ------------------------------------------------------------ Web Playback SDK

  function ensurePlayer() {
    if (!state.accessToken || !config.loggedIn || state.player) return;
    if (!window.isSecureContext) {
      setStatus("Spotify 플레이어는 HTTPS 또는 localhost(127.0.0.1 포함)에서만 사용할 수 있어요.");
      return;
    }
    if (window.Spotify) {
      connectPlayer();
      return;
    }
    window.onSpotifyWebPlaybackSDKReady = connectPlayer;
    if (!document.getElementById("spotify-web-playback-sdk")) {
      const script = document.createElement("script");
      script.id = "spotify-web-playback-sdk";
      script.src = "https://sdk.scdn.co/spotify-player.js";
      script.async = true;
      script.onerror = () => setStatus("Spotify 플레이어 SDK를 불러오지 못했어요.");
      document.body.appendChild(script);
    }
  }

  function connectPlayer() {
    if (state.player || !window.Spotify) return;
    const player = new window.Spotify.Player({
      name: "SONORA Web Player",
      getOAuthToken: (callback) => callback(state.accessToken),
      volume: state.volume,
    });
    state.player = player;

    player.addListener("ready", (payload) => {
      if (!payload || !payload.device_id) return;
      state.deviceId = payload.device_id;
      setStatus("Spotify 플레이어가 준비됐어요.");
      startPolling();
      maybeAutoPlay();
    });
    player.addListener("not_ready", () => {
      state.deviceId = "";
      setStatus("Spotify 플레이어 연결이 끊겼어요.");
    });
    player.addListener("initialization_error", (payload) => {
      setStatus(
        `Spotify 플레이어 오류: ${payload?.message ?? "초기화 실패"}. Premium 계정, 브라우저의 보호된 콘텐츠 설정, 광고·추적 차단 확장 기능을 확인해 주세요.`,
      );
    });
    player.addListener("authentication_error", (payload) => {
      setStatus(`Spotify 인증 오류: ${payload?.message ?? "다시 로그인해 주세요."}`);
    });
    player.addListener("account_error", (payload) => {
      setStatus(`Spotify 계정 오류: ${payload?.message ?? "계정을 확인해 주세요."}`);
    });
    player.addListener("playback_error", (payload) => {
      setStatus(`Spotify 재생 오류: ${payload?.message ?? "재생할 수 없어요."}`);
    });
    player.addListener("player_state_changed", (playbackState) => {
      if (!playbackState) return;
      state.loadedTrackId = playbackState.track_window?.current_track?.id ?? "";
      state.position = playbackState.position ?? 0;
      state.duration = playbackState.duration ?? 0;
      if (typeof playbackState.paused === "boolean") state.isPlaying = !playbackState.paused;
      render();
    });

    player
      .connect()
      .then((connected) => {
        if (!connected) setStatus("Spotify 플레이어에 연결하지 못했어요. 다시 로그인해 주세요.");
      })
      .catch((error) => {
        setStatus(error instanceof Error ? error.message : "Spotify 플레이어 연결에 실패했어요.");
      });
  }

  function startPolling() {
    window.clearTimeout(state.pollTimer);
    const sync = async () => {
      const player = state.player;
      if (!player || !state.deviceId) return;
      try {
        const playbackState = await player.getCurrentState();
        if (playbackState) {
          const trackId = playbackState.track_window?.current_track?.id ?? "";
          state.loadedTrackId = trackId;
          state.duration = playbackState.duration;
          if (!state.isSeeking) state.position = playbackState.position;
          state.isPlaying = !playbackState.paused;
          const track = state.selectedTrack;
          const message = el.status.textContent || "";
          if (
            track &&
            trackId === track.trackId &&
            !playbackState.paused &&
            (message.startsWith("Spotify에 재생을 요청하고 있어요.") ||
              message.startsWith("재생 요청은 전송됐지만"))
          ) {
            setStatus(`${track.trackName} 재생 중이에요.`);
          }
          render();
        }
      } catch (error) {
        setStatus(error instanceof Error ? error.message : "Spotify 재생 상태를 확인하지 못했어요.");
      } finally {
        state.pollTimer = window.setTimeout(sync, 1000);
      }
    };
    sync();
  }

  function maybeAutoPlay() {
    if (state.autoPlayPending && state.deviceId && state.accessToken && state.selectedTrack && config.loggedIn) {
      state.autoPlayPending = false;
      playTrack(state.selectedTrack);
    }
  }

  // ------------------------------------------------------------ 재생 제어

  function requireAppLogin() {
    if (config.loggedIn) return true;
    setStatus("음악을 재생하려면 먼저 SONORA에 로그인해 주세요.");
    window.location.assign(config.loginUrl);
    return false;
  }

  const wait = (milliseconds) => new Promise((resolve) => window.setTimeout(resolve, milliseconds));

  async function waitForTrack(player, trackId) {
    let playbackState = null;
    for (let attempt = 0; attempt < 5; attempt += 1) {
      playbackState = await player.getCurrentState();
      if (playbackState?.track_window?.current_track?.id === trackId && !playbackState.paused) break;
      if (attempt < 4) await wait(500);
    }
    return playbackState;
  }

  async function readSpotifyError(response) {
    const text = await response.text();
    if (!text) return "";
    try {
      const result = JSON.parse(text);
      if (typeof result?.error === "string") return result.error;
      if (typeof result?.error?.message === "string") return result.error.message;
    } catch (error) {
      if (!(error instanceof SyntaxError)) throw error;
    }
    return text;
  }

  async function playTrack(track) {
    if (!track) {
      setStatus("먼저 재생할 곡을 선택해 주세요.");
      return;
    }
    const requestId = ++state.playRequestId;
    const previousTrack = state.selectedTrack;
    setSelectedTrack(track);
    if (!requireAppLogin()) return;
    if (!state.accessToken) {
      setStatus("Spotify에 로그인한 뒤 재생할 수 있어요.");
      sessionStorage.setItem(KEY.pendingTrack, JSON.stringify(track));
      await connectSpotify();
      return;
    }
    if (!state.deviceId || !state.player) {
      setStatus("Spotify 플레이어를 준비 중이에요. 잠시 후 다시 눌러 주세요.");
      state.autoPlayPending = true;
      ensurePlayer();
      return;
    }

    const player = state.player;
    state.isStarting = true;
    render();
    setStatus("Spotify에 재생을 요청하고 있어요.");
    try {
      await player.activateElement();
      const currentState = await player.getCurrentState();
      const currentTrackId = currentState?.track_window?.current_track?.id;
      if (currentState?.paused && (currentTrackId === track.trackId || state.loadedTrackId === track.trackId)) {
        await player.resume();
        state.position = currentState.position ?? state.position;
        state.isPlaying = true;
        setStatus(`${track.trackName} 재생 중이에요.`);
        sessionStorage.removeItem(KEY.pendingTrack);
        return;
      }

      const response = await fetch(
        `https://api.spotify.com/v1/me/player/play?device_id=${encodeURIComponent(state.deviceId)}`,
        {
          method: "PUT",
          headers: { Authorization: `Bearer ${state.accessToken}`, "Content-Type": "application/json" },
          body: JSON.stringify({ uris: [`spotify:track:${track.trackId}`] }),
        },
      );
      if (!response.ok) {
        const message = await readSpotifyError(response);
        throw new Error(`Spotify 재생 요청 실패 (${response.status})${message ? `: ${message}` : ""}`);
      }

      let playbackState = await waitForTrack(player, track.trackId);
      if (playbackState?.track_window?.current_track?.id === track.trackId && playbackState.paused) {
        await player.resume();
        playbackState = await waitForTrack(player, track.trackId);
      }

      const isTrackPlaying =
        playbackState?.track_window?.current_track?.id === track.trackId && !playbackState.paused;
      state.isPlaying = isTrackPlaying;
      setStatus(
        isTrackPlaying
          ? `${track.trackName} 재생 중이에요.`
          : "재생 요청은 전송됐지만 Spotify 재생이 확인되지 않았어요. Premium 계정인지, 다른 Spotify 기기에서 재생 중인지 확인한 뒤 다시 눌러 주세요.",
      );
      sessionStorage.removeItem(KEY.pendingTrack);
    } catch (error) {
      if (requestId === state.playRequestId) setSelectedTrack(previousTrack);
      setStatus(error instanceof Error ? error.message : "Spotify 재생에 실패했어요.");
    } finally {
      state.isStarting = false;
      render();
    }
  }

  async function togglePlayback() {
    const track = state.selectedTrack;
    if (!track) {
      setStatus("먼저 재생할 곡을 선택해 주세요.");
      return;
    }
    if (!requireAppLogin()) return;
    const player = state.player;
    if (!player) {
      await playTrack(track);
      return;
    }
    try {
      const playbackState = await player.getCurrentState();
      const currentlyPlaying = playbackState ? !playbackState.paused : state.isPlaying;
      if (currentlyPlaying) {
        await player.pause();
        state.isPlaying = false;
      } else if (playbackState?.paused || playbackState?.track_window?.current_track?.id || state.loadedTrackId) {
        await player.activateElement();
        await player.resume();
        if (playbackState) state.position = playbackState.position;
        state.isPlaying = true;
      } else {
        await playTrack(track);
      }
      render();
    } catch (error) {
      setStatus(error instanceof Error ? error.message : "재생 상태를 변경하지 못했어요.");
    }
  }

  async function seekPlayback(position) {
    const player = state.player;
    if (!player || state.duration <= 0) {
      state.isSeeking = false;
      return;
    }
    try {
      await player.seek(position);
      state.position = position;
    } catch (error) {
      setStatus(error instanceof Error ? error.message : "재생 위치를 변경하지 못했어요.");
    } finally {
      state.isSeeking = false;
      render();
    }
  }

  // ------------------------------------------------------------ 이벤트 연결

  function bindEvents() {
    document.addEventListener("click", (event) => {
      const button = event.target instanceof Element ? event.target.closest("[data-play-track]") : null;
      if (!button) return;
      event.preventDefault();
      const track = parseTrack(button.dataset.playTrack);
      if (track) playTrack(track);
    });

    el.play.addEventListener("click", () => togglePlayback());
    el.connect.addEventListener("click", () => (state.accessToken ? disconnectSpotify() : connectSpotify()));
    el.status.addEventListener("click", () => {
      el.status.hidden = true;
    });

    const isSeekKey = (key) => key.startsWith("Arrow") || key === "Home" || key === "End";
    el.progress.addEventListener("pointerdown", () => {
      state.isSeeking = true;
    });
    el.progress.addEventListener("input", () => {
      state.position = Number(el.progress.value);
      el.position.textContent = formatTime(state.position);
    });
    el.progress.addEventListener("pointerup", () => seekPlayback(Number(el.progress.value)));
    el.progress.addEventListener("pointercancel", () => seekPlayback(Number(el.progress.value)));
    el.progress.addEventListener("keydown", (event) => {
      if (isSeekKey(event.key)) state.isSeeking = true;
    });
    el.progress.addEventListener("keyup", (event) => {
      if (isSeekKey(event.key)) seekPlayback(Number(el.progress.value));
    });
    el.progress.addEventListener("blur", () => {
      if (state.isSeeking) seekPlayback(Number(el.progress.value));
    });

    el.volume.addEventListener("input", () => {
      state.volume = Number(el.volume.value);
      sessionStorage.setItem(KEY.volume, String(state.volume));
      if (state.player && state.deviceId) {
        state.player.setVolume(state.volume).catch((error) => {
          setStatus(error instanceof Error ? error.message : "음량을 변경하지 못했어요.");
        });
      }
    });
  }

  // ------------------------------------------------------------ 시작

  async function init() {
    bindEvents();

    const storedVolume = Number(sessionStorage.getItem(KEY.volume));
    if (sessionStorage.getItem(KEY.volume) !== null && storedVolume >= 0 && storedVolume <= 1) {
      state.volume = storedVolume;
    }
    el.volume.value = String(state.volume);
    state.selectedTrack = parseTrack(sessionStorage.getItem(KEY.selectedTrack));
    render();

    if (await handleOAuthCallback()) return;
    if (!state.accessToken) restoreSpotifySession();

    const pendingTrack = takePendingTrack();
    if (pendingTrack) {
      setSelectedTrack(pendingTrack);
      state.autoPlayPending = true;
    }
    ensurePlayer();
    render();
  }

  init();
})();
