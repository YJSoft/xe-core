# Tools

## Build
엑스나루 배포 패키지는 Grunt로 만든다. *nix 환경에서 Node.js를 실행할 수 있어야 한다.

### 빌드 도구 설치

Node.js 26 LTS에서 저장소 루트의 잠금 파일로 Grunt와 플러그인을 설치한다.

```sh
npm ci
```

## Build
`master`와 `stable-1.11`에 Grunt 압축 입력이나 빌드 설정을 푸시하면 GitHub Actions가 산출물을 갱신한다. 변경된 산출물은 같은 브랜치에 `MINIFY`라는 별도 커밋으로 올라온다. 릴리스 태그를 만들 때는 해당 작업이 끝난 브랜치의 최신 커밋을 사용한다.

build 명령으로 zip, tgz 포맷으로 패키징을 수행하며 지정한 대상의 변경된 파일만을 묶은 changed 파일을 함께 생성한다.

> npm exec -- grunt build`:from`:`to`

`from`, `to`에는 commit hash 또는 tag, branch를 지정할 수 있다. 패키지는 `to`에 지정한 대상을 기준으로하며 `from`과 `to`사이에 변경된 파일들 changed 파일을 별도로 생성한다.

> npm exec -- grunt build:`old_tag`:`current_tag`

이와 같이 지정하면 `old_tag`로부터 `current_tag` 사이의 변경된 파일만을 묶은 `xnaru.current_tag.changed.*` 파일과 `xnaru.current_tag.*`파일을 생성한다.

`from`을 생략하여 `build:master`(master는 branch이다)와 같이 지정하면 `master`의 최신 상태로 빌드하며 changed 파일을 생성하지 않는다.

API 문서 배포 작업인 `npm exec -- gulp doxygen-deploy`는 현재 저장소의 `gh-pages` 브랜치를 사용한다. 별도 문서 저장소를 쓰려면 `XNARU_API_DOCS_REMOTE`에 해당 Git 주소를 지정한다.

### Build 수행 시 포함하는 패키지
Build 수행 시 일부 확장 기능을 가져와 함게 패키징한다. 지정한 각 저장소의 master 브랜치로부터 코드를 가져오므로 **Build 수행 전에 각 저장소의 master 상태를 확인하도록 한다.**

* board 모듈
 *  https://github.com/xpressengine/xe-module-board
* krzip 모듈
 *  https://github.com/xpressengine/xe-module-krzip
* syndication 모듈
 *  https://github.com/xpressengine/xe-module-syndication

## Task
.js, .css, .php 파일들에 대해 문법 검사 및 권장 코드를 확인할 수 있으며 minify 등의 작업을 수행할 수 있다.

### Lint
.js, .css, .php 파일에 대해 문법 검사 등을 수행한다.
> npm exec -- grunt lint

다음과 같이 선택적으로 수행할 수 있다.

#### JS Lint (jshint)
`lint`가 아닌 `hint`임에 주의.
> npm exec -- grunt jshint

#### CSS Lint
> npm exec -- grunt csslint

### Minify
.js, .css 파일의 공백을 지우는 등 minify 동작을 수행할 수 있으며 대상은 Gruntfile.js 파일에 정의되어 있다.

 > npm exec -- grunt minify
