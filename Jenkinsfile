pipeline {
    agent any

    environment {
        COMPOSE_PROJECT_NAME = "ecom_laravel_ci_${env.BUILD_NUMBER}"
        IMAGE_TAG            = "${env.TAG_NAME ?: (env.GIT_COMMIT ? env.GIT_COMMIT.take(8) : env.BUILD_NUMBER)}"
        VPS_DEPLOY_USER      = "${env.VPS_DEPLOY_USER ?: 'deploy'}"
        VPS_APP_DIR          = "${env.VPS_APP_DIR ?: '/opt/ecommerce-laravel'}"
    }

    stages {
        stage('Checkout') {
            steps {
                checkout scm
            }
        }

        stage('Build Backend & Mock Images') {
            parallel {
                stage('Build Laravel Image') {
                    steps {
                        sh "docker build -t ecommerce-laravel-api:${IMAGE_TAG} ./backend"
                    }
                }
                stage('Build Payment Mock Image') {
                    steps {
                        sh "docker build -t ecommerce-laravel-payment-mock:${IMAGE_TAG} ./services/payment-mock"
                    }
                }
            }
        }

        stage('Lint & Static Analysis') {
            steps {
                sh "docker run --rm ecommerce-laravel-api:${IMAGE_TAG} vendor/bin/pint --test"
                sh "docker run --rm ecommerce-laravel-api:${IMAGE_TAG} vendor/bin/phpstan analyse --memory-limit=512M --no-progress"
            }
        }

        stage('Unit Tests') {
            parallel {
                stage('Laravel Unit Tests') {
                    steps {
                        sh "docker run --rm ecommerce-laravel-api:${IMAGE_TAG} vendor/bin/phpunit --testsuite Unit"
                    }
                }
                stage('Payment Mock Tests') {
                    steps {
                        sh "docker run --rm ecommerce-laravel-payment-mock:${IMAGE_TAG} node --test tests/payment-mock.test.ts"
                    }
                }
            }
        }

        stage('Integration Tests') {
            steps {
                sh 'docker compose up -d postgres mysql redis meilisearch minio minio-init payment-mock api'
                sh 'docker compose exec -T -e RUN_INTEGRATION_TESTS=1 api vendor/bin/phpunit --testsuite Integration'
            }
        }

        stage('Build Frontend Production Image') {
            when {
                anyOf {
                    branch 'develop'
                    branch 'release/*'
                    branch 'main'
                    buildingTag()
                }
            }
            steps {
                sh "docker build -t ecommerce-laravel-frontend:${IMAGE_TAG} ./frontend"
            }
        }

        stage('Deploy to Staging VPS') {
            when {
                branch 'develop'
            }
            steps {
                script {
                    if (env.STAGING_VPS_HOST) {
                        sshagent(credentials: ['vps-ssh-key']) {
                            sh """
                              ssh -o StrictHostKeyChecking=no ${VPS_DEPLOY_USER}@${STAGING_VPS_HOST} '
                                cd ${VPS_APP_DIR} &&
                                git fetch origin develop &&
                                git checkout develop &&
                                git reset --hard origin/develop &&
                                docker compose up --build -d
                              '
                            """
                        }
                    } else {
                        echo "STAGING_VPS_HOST not configured yet — skipping remote SSH deploy (local CI simulation mode). See docs/CICD_VPS_DEPLOY.md."
                    }
                }
            }
        }

        stage('QA Release Gate') {
            when {
                branch 'release/*'
            }
            steps {
                echo "Release candidate ${env.BRANCH_NAME} passed full automated CI suite. Ready for QA regression testing before merge to main."
            }
        }

        stage('Production Approval & Deploy to VPS') {
            when {
                tag pattern: 'v\\d+\\.\\d+\\.\\d+.*', comparator: 'REGEXP'
            }
            steps {
                input message: "Approve Production VPS deployment for release tag ${env.TAG_NAME}?", ok: "Deploy ${env.TAG_NAME}"
                script {
                    if (env.PROD_VPS_HOST) {
                        sshagent(credentials: ['vps-ssh-key']) {
                            sh """
                              ssh -o StrictHostKeyChecking=no ${VPS_DEPLOY_USER}@${PROD_VPS_HOST} '
                                cd ${VPS_APP_DIR} &&
                                git fetch --tags origin &&
                                git checkout tags/${env.TAG_NAME} &&
                                docker compose up --build -d
                              '
                            """
                        }
                    } else {
                        echo "PROD_VPS_HOST not configured yet — release ${env.TAG_NAME} approved (local CI simulation mode). See docs/CICD_VPS_DEPLOY.md."
                    }
                }
            }
        }
    }

    post {
        always {
            sh 'docker compose down -v || true'
        }
    }
}
