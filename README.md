# SONORA

MBTI 성향을 바탕으로 음악을 추천해 주는 음악 스트리밍 웹 서비스입니다.
데이터베이스 수업 팀 프로젝트로 만들었습니다.

## 주요 기능

- 회원가입 / 로그인 (가입할 때 MBTI 수치 입력 가능)
- MBTI 기반 음악 추천: 성향 수치에 맞는 곡을 장르별로 묶어서 보여줌
- 곡 검색, 장르별 탐색
- 곡 상세 페이지에서 분위기가 비슷한 곡 추천
- 플레이리스트 만들기, 곡 추가, 순서 바꾸기, 삭제
- Spotify 계정을 연결해서 사이트에서 바로 재생 (Premium 계정 필요)

## 사용 기술

- PHP 8.1, Apache
- Oracle Database (OCI8)
- HTML, CSS, JavaScript
- Spotify Web Playback SDK

## 폴더 구조

```
index.php       홈, 장르 탐색
recommend.php   MBTI 추천
search.php      음악 검색
track.php       곡 상세, 유사 곡 추천
mypage.php      계정 설정, 플레이리스트 관리
action.php      폼 처리 (로그인, 회원가입, 플레이리스트 등)
inc/            DB 연결, 기능별 함수
assets/         CSS, Spotify 재생 스크립트
```

## 추천 방식

1. 사용자의 E, N, T, J 수치(0~100)를 0~1 사이 값으로 바꿉니다.
2. 회귀식으로 danceability, energy 등 오디오 피처 9개 값을 계산하고 정규화합니다. 식은 `mbti_벡터_변환식.txt`에 있습니다.
3. 이 값과 `SOUND_FEATURE` 테이블에 있는 각 곡의 피처 사이 거리를 SQL에서 계산해서, 가까운 곡 200개를 가져옵니다.
4. 가져온 곡을 장르별로 묶어서 곡이 많은 장르부터 보여줍니다.

곡 상세 페이지의 유사 곡 추천도 같은 방식인데, MBTI 대신 그 곡의 오디오 피처를 기준으로 거리를 계산합니다.

## 실행 방법

1. PHP 8과 OCI8 확장이 설치된 웹 서버에 파일을 올립니다.
2. `.env.example`을 복사해서 `.env`를 만들고 DB 접속 정보와 Spotify Client ID를 적습니다.
3. 웹 서버 계정이 `.env`를 읽을 수 있도록 권한을 줍니다.
4. Spotify 재생은 HTTPS 주소에서만 됩니다. Spotify Developer Dashboard의 Redirect URI에 사이트 주소를 등록해야 합니다.

## 팀원 및 역할

| 이름 | 담당 | 주요 파일 |
| --- | --- | --- |
| 최인찬 | 회원가입/로그인, 세션 관리, 홈 장르 탐색, 음악 검색 | `inc/users.php`, `inc/auth.php`, `index.php`, `search.php` |
| 김용원 | DB 연결, 화면 디자인, 공통 레이아웃, 폼 처리, 서버 배포 | `inc/db.php`, `assets/style.css`, `inc/view.php`, `action.php` |
| 송주원 | MBTI 추천 알고리즘, 곡 상세 및 유사 곡 추천 | `inc/mbti.php`, `inc/music.php`, `recommend.php`, `track.php` |
| 김채원 | 플레이리스트 기능, Spotify 재생 연동 | `inc/playlists.php`, `mypage.php`, `assets/player.js` |
