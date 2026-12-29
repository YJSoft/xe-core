YJSoft XE Fork
============

[![License](https://img.shields.io/badge/license-GPLv2%2B-brightgreen.svg)](LICENSE)
[![Latest release](http://img.shields.io/github/release/YJSoft/xe-core.svg)](https://github.com/YJSoft/xe-core/releases)
[![CI](https://github.com/YJSoft/xe-core/actions/workflows/ci.yml/badge.svg)](https://github.com/YJSoft/xe-core/actions/workflows/ci.yml)

YJSoft XE Fork는 누구나 쉽고 편하고 자유롭게 콘텐츠를 발행을 할 수 있도록 하기 위한 CMS(Content Management System)인 XpressEngine의 비공식 보안 패치 버전입니다.
오픈소스 라이선스로 누구나 사용 또는 개작할 수 있습니다.

본 저장소는 [XEHub 저장소](https://github.com/xpressengine/xe-core)에서 시작한 포크이며, 검색 편의성 등을 위해 독립적으로 운영하고 있습니다.

### 확장형 구조

XE 코어는 모듈, 애드온, 에디터 컴포넌트, 위젯, 레이아웃의 구조를 기반으로 결과물을 생성합니다.

이렇게 각각의 기능과 디자인이 구조적으로 연결되는 모듈형 구조는 개발 및 유지보수를 쉽게 하도록 도와주며 관리자는 손쉽게 설정과 디자인을 변경할 수 있습니다.

레이아웃, 모듈 스킨 그리고 위젯의 스타일과 스킨을 활용하면 여러분만의 개성을 가진 웹 사이트를 만들 수 있습니다. XE와 함께 더 다채롭고 개성있는 웹사이트를 만들어보세요!

## 설치와 업데이트

[포크 릴리스](https://github.com/YJSoft/xe-core/releases)에서 대상 버전의 변경 사항을 확인하고 배포 파일을 받으세요. XE 공식 배포본을 사용하는 경우 [공식 릴리스](https://github.com/xpressengine/xe-core/releases)의 안내를 따르세요. GitHub가 자동 생성하는 Source code 압축 파일은 배포 파일과 다를 수 있습니다.

새 설치나 코어 전체 교체에는 전체판을 사용하세요. 릴리스에서 변경판(`.changed.zip` 또는 `.changed.tar.gz`)을 제공하는 경우에는 안내된 이전 버전에서 업데이트할 때만 사용하세요.

기존 사이트를 업데이트할 때는 다음 순서로 진행하세요.

1. DB와 사이트 파일을 같은 시점으로 백업하세요. `files/`와 별도로 설치한 확장 기능도 포함하세요.
2. 복제한 사이트에서 업데이트와 복원을 먼저 시험하세요. 여러 버전을 건너뛸 때는 릴리스 안내에서 중간 업데이트가 필요한지 확인하세요.
3. 기존 `files/`와 확장을 보존하면서 파일을 교체하고, 관리자 화면에서 필요한 모듈 업데이트와 캐시파일 재생성을 실행하세요.
4. PC와 모바일에서 로그인, 글쓰기, 댓글, 첨부파일 업로드와 다운로드를 확인하세요.

### 코드 공헌 가이드
보안 패치나 PHP 상위 버전에서 발생하는 오동작을 수정하는 것 이외 코드 공헌은 받지 않습니다.

## Server Requirements
* PHP version greater than 5.3.0 and less than 8.0.0 (But recommend PHP >= 5.5.0)
* MYSQL version 4.1 or greater (But recommend MYSQL >= 5.x)
* XML Library
* GD Library
* Fileinfo Extension
* ICONV
* session.auto_start = Off (php.ini)

## Contributors
https://github.com/YJSoft/xe-core/graphs/contributors

## License

이 변경을 포함한 배포본부터 YJSoft XE Fork 코어는 GNU 일반 공중 사용 허가서 제2판 또는 그 이후 판(`GPL-2.0-or-later`)에 따라 배포됩니다. [라이선스 전문](LICENSE)

이전 배포본의 이용 조건은 해당 버전의 라이선스 파일에서 확인할 수 있습니다. 별도의 라이선스를 명시한 구성요소에는 해당 라이선스가 적용됩니다.

XpressEngine의 이름 및 로고는 (주)엑스이허브 소유입니다. [브랜드 가이드라인](https://xe1.xpressengine.com/brand)에 따라 XpressEngine의 이름 및 로고를 사용하고 있습니다.

Copyright 2014 XEHub. <https://www.xehub.io>
