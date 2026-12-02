pipeline {
    agent any

    options {
        timestamps()
        buildDiscarder(logRotator(numToKeepStr: '20'))
        disableConcurrentBuilds()
    }

    environment {
        DOCKERHUB_USER = 'ahmadnurabid'
        API_IMAGE      = "${DOCKERHUB_USER}/kodepromo-api"
        DEMO_IMAGE     = "${DOCKERHUB_USER}/kodepromo-demo"
        COMPOSE_FILE   = 'docker-compose.yml'
        DOCKER_BIN     = 'C:\\Program Files\\Docker\\Docker\\resources\\bin'
        PATH           = "${DOCKER_BIN};C:\\ProgramData\\DockerDesktop\\version-bin;${env.Path ?: env.PATH}"
        DOCKER_HOST    = 'tcp://localhost:2375'
    }

    stages {
        stage('Checkout') {
            steps {
                checkout scm
                script {
                    env.GIT_SHORT_COMMIT = bat(
                        script: '@git rev-parse --short HEAD',
                        returnStdout: true
                    ).readLines().findAll { it?.trim() }?.last()?.trim() ?: 'unknown'
                }
            }
        }

        stage('Test') {
            steps {
                bat """
                    set "PATH=%DOCKER_BIN%;C:\\ProgramData\\DockerDesktop\\version-bin;%PATH%"
                    docker info
                    docker build --target test -t kodepromo-api:test-%BUILD_NUMBER% ./api
                    docker rmi -f kodepromo-api:test-%BUILD_NUMBER% >nul 2>&1 || exit /b 0
                """
            }
        }

        stage('Build Images') {
            steps {
                bat """
                    set "PATH=%DOCKER_BIN%;C:\\ProgramData\\DockerDesktop\\version-bin;%PATH%"
                    docker build --target runtime -t %API_IMAGE%:%BUILD_NUMBER%-%GIT_SHORT_COMMIT% -t %API_IMAGE%:latest ./api
                    docker build -t %DEMO_IMAGE%:%BUILD_NUMBER%-%GIT_SHORT_COMMIT% -t %DEMO_IMAGE%:latest ./ecommerce-demo
                """
            }
        }

        stage('Push Images') {
            steps {
                withCredentials([usernamePassword(
                    credentialsId: 'dockerhub-credentials',
                    usernameVariable: 'DH_USER',
                    passwordVariable: 'DH_PASS'
                )]) {
                    bat """
                        set "PATH=%DOCKER_BIN%;C:\\ProgramData\\DockerDesktop\\version-bin;%PATH%"
                        echo %DH_PASS% | docker login -u %DH_USER% --password-stdin
                        docker push %API_IMAGE%:%BUILD_NUMBER%-%GIT_SHORT_COMMIT%
                        docker push %API_IMAGE%:latest
                        docker push %DEMO_IMAGE%:%BUILD_NUMBER%-%GIT_SHORT_COMMIT%
                        docker push %DEMO_IMAGE%:latest
                    """
                }
            }
        }

        stage('Approval') {
            steps {
                input message: "Setujui deployment KodePromo build #${BUILD_NUMBER} (${GIT_SHORT_COMMIT})?",
                      ok: 'Approve & Deploy'
            }
        }

        stage('Deploy') {
            steps {
                bat """
                    set "PATH=%DOCKER_BIN%;C:\\ProgramData\\DockerDesktop\\version-bin;%PATH%"
                    set DOCKERHUB_USERNAME=%DOCKERHUB_USER%
                    set IMAGE_TAG=%BUILD_NUMBER%-%GIT_SHORT_COMMIT%
                    docker compose -f %COMPOSE_FILE% pull
                    docker compose -f %COMPOSE_FILE% up -d --remove-orphans
                """
            }
        }

        stage('Smoke Test') {
            steps {
                bat """
                    set "PATH=%DOCKER_BIN%;C:\\ProgramData\\DockerDesktop\\version-bin;%PATH%"
                    docker compose -f %COMPOSE_FILE% ps
                    powershell -NoProfile -Command "\$ok = \$false; for (\$i=1; \$i -le 15; \$i++) { try { \$r = Invoke-WebRequest -Uri 'http://localhost:8000/health' -UseBasicParsing -TimeoutSec 3; if (\$r.StatusCode -eq 200) { Write-Host 'Smoke test /health OK'; \$ok = \$true; break } } catch {} Start-Sleep -Seconds 2 }; if (-not \$ok) { Write-Error 'Smoke test /health gagal'; exit 1 }"
                """
            }
        }
    }

    post {
        success {
            echo "Pipeline KodePromo build #${BUILD_NUMBER} (${GIT_SHORT_COMMIT}) SUKSES."
        }
        failure {
            echo "Pipeline KodePromo build #${BUILD_NUMBER} GAGAL."
        }
        aborted {
            echo "Pipeline KodePromo build #${BUILD_NUMBER} DI-ABORT / DITOLAK pada tahap approval."
        }
    }
}