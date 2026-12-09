pipeline {
    agent any

    environment {
        COMPOSE_PROJECT_NAME = "ecom_laravel_ci_${env.BUILD_NUMBER}"
        IMAGE_TAG = "${env.GIT_COMMIT ? env.GIT_COMMIT.take(8) : env.BUILD_NUMBER}"
    }

    stages {
        stage('Checkout') {
            steps {
                checkout scm
            }
        }

        stage('Build Backend Image') {
            steps {
                sh "docker build -t ecommerce-laravel-api:${IMAGE_TAG} ./backend"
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
                        sh "docker build -t ecommerce-laravel-payment-mock:${IMAGE_TAG} ./services/payment-mock"
                        sh "docker run --rm ecommerce-laravel-payment-mock:${IMAGE_TAG} node --test tests/payment-mock.test.ts"
                    }
                }
            }
        }

        stage('Integration Tests') {
            steps {
                sh 'docker compose up -d postgres mysql redis minio minio-init payment-mock api'
                sh 'docker compose exec -T -e RUN_INTEGRATION_TESTS=1 api vendor/bin/phpunit --testsuite Integration'
            }
        }

        stage('Build Supporting Images') {
            steps {
                sh "docker build -t ecommerce-laravel-payment-mock:${IMAGE_TAG} ./services/payment-mock"
                sh "docker build -t ecommerce-laravel-frontend:${IMAGE_TAG} ./frontend"
            }
        }

        stage('Deploy Staging') {
            when { branch 'main' }
            steps {
                echo "Deploying ecommerce-laravel:${IMAGE_TAG} to Staging..."
            }
        }

        stage('Production Approval & Deploy') {
            when { branch 'main' }
            steps {
                input message: "Approve production deployment of ecommerce-laravel:${IMAGE_TAG}?"
                echo "Deploying ecommerce-laravel:${IMAGE_TAG} to Production..."
            }
        }
    }

    post {
        always {
            sh 'docker compose down -v || true'
        }
    }
}
