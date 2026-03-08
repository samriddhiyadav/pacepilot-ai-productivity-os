#!/usr/bin/env python
"""
Habit Engine - AI-powered habit analysis and prediction system

This script provides:
- Habit pattern analysis
- Optimal time prediction for new habits
- Streak maintenance functionality
"""

import json
import sys
import logging
from datetime import datetime, timedelta
from typing import Dict, Any, Optional, List
import mysql.connector
from mysql.connector import Error
from transformers import pipeline, Pipeline

# Configure logging
logging.basicConfig(
    level=logging.INFO,
    format='%(asctime)s - %(name)s - %(levelname)s - %(message)s'
)
logger = logging.getLogger(__name__)

class HabitEngine:
    """Main engine class for habit analysis and predictions"""
    
    def __init__(self, config: Dict[str, Any]):
        """
        Initialize the HabitEngine with configuration
        
        Args:
            config: Dictionary containing configuration parameters
                   (db_host, db_name, db_user, db_pass, db_charset, hf_task_model)
        """
        self.config = config
        self.nlp: Optional[Pipeline] = None
        
        try:
            self.nlp = pipeline(
                "text-classification",
                model=self.config.get('hf_task_model', 'distilbert-base-uncased')
            )
        except Exception as e:
            logger.error(f"Failed to initialize NLP model: {str(e)}")
            raise
    
    def get_db_connection(self) -> Optional[mysql.connector.connection.MySQLConnection]:
        """Establish and return a database connection"""
        try:
            return mysql.connector.connect(
                host=self.config['db_host'],
                database=self.config['db_name'],
                user=self.config['db_user'],
                password=self.config['db_pass'],
                charset=self.config.get('db_charset', 'utf8mb4')
            )
        except Error as e:
            logger.error(f"Database connection error: {str(e)}")
            return None
    
    def analyze_habit_patterns(self, user_id: int) -> Dict[str, Any]:
        """
        Analyze a user's habit patterns and provide suggestions
        
        Args:
            user_id: ID of the user to analyze
            
        Returns:
            Dictionary containing analysis results
        """
        analysis = {
            'status': 'success',
            'consistency_score': 0,
            'best_time_of_day': None,
            'suggestions': [],
            'error': None
        }
        
        try:
            connection = self.get_db_connection()
            if not connection:
                analysis['status'] = 'error'
                analysis['error'] = 'Database connection failed'
                return analysis
                
            with connection.cursor(dictionary=True) as cursor:
                # Get user's habits and completion data
                query = """
                SELECT h.id, h.name, h.frequency, h.streak, h.last_completed,
                       COUNT(c.id) as completions
                FROM habits h
                LEFT JOIN habit_completions c ON h.id = c.habit_id
                WHERE h.user_id = %s
                GROUP BY h.id
                """
                cursor.execute(query, (user_id,))
                habits = cursor.fetchall()
                
                if not habits:
                    analysis['status'] = 'no_habits'
                    return analysis
                
                # Calculate consistency metrics
                total_streaks = sum(h['streak'] for h in habits)
                max_possible_streak = len(habits) * 30  # 30 day period
                analysis['consistency_score'] = min(100, int((total_streaks / max_possible_streak) * 100))
                
                # Time pattern analysis
                analysis['best_time_of_day'] = self._determine_best_time(habits)
                
                # Generate personalized suggestions
                analysis['suggestions'] = self._generate_suggestions(habits)
                
                # Add AI-generated feedback
                self._add_ai_feedback(habits, analysis)
                
        except Error as e:
            analysis['status'] = 'error'
            analysis['error'] = str(e)
            logger.error(f"Habit analysis failed for user {user_id}: {str(e)}")
        finally:
            if connection and connection.is_connected():
                connection.close()
        
        return analysis
    
    def _determine_best_time(self, habits: List[Dict[str, Any]]) -> str:
        """Determine the best time of day based on habit patterns"""
        morning_keywords = ['meditate', 'journal', 'yoga', 'breakfast']
        morning_habits = sum(
            1 for h in habits 
            if any(kw in h['name'].lower() for kw in morning_keywords)
        )
        return "morning" if morning_habits > len(habits)/2 else "evening"
    
    def _generate_suggestions(self, habits: List[Dict[str, Any]]) -> List[str]:
        """Generate personalized habit suggestions"""
        suggestions = []
        today = datetime.now().date()
        
        for habit in habits:
            last_completed = habit['last_completed']
            
            if last_completed and (today - last_completed).days > 2:
                suggestions.append(
                    f"Looks like you missed {habit['name']}. Want to reschedule?"
                )
            elif habit['streak'] < 3:
                suggestions.append(
                    f"Try pairing {habit['name']} with an existing routine"
                )
        
        return suggestions
    
    def _add_ai_feedback(self, habits: List[Dict[str, Any]], analysis: Dict[str, Any]) -> None:
        """Add AI-generated feedback to the analysis"""
        if not self.nlp:
            return
            
        habit_text = " ".join(h['name'] for h in habits)
        try:
            nlp_result = self.nlp(habit_text[:512])  # Limit input size
            if any(r['label'] == 'POSITIVE' and r['score'] > 0.8 for r in nlp_result):
                analysis['suggestions'].append("Great habit diversity! Keep it up!")
        except Exception as e:
            logger.warning(f"AI feedback generation failed: {str(e)}")
    
    def predict_optimal_habit_time(self, habit_name: str, user_id: int) -> Dict[str, Any]:
        """
        Predict the optimal time for a new habit
        
        Args:
            habit_name: Name of the new habit
            user_id: ID of the user
            
        Returns:
            Dictionary containing prediction results
        """
        result = {
            'status': 'success',
            'optimal_time': 'morning',  # default
            'confidence': 0.7,
            'error': None
        }
        
        try:
            # Rule-based prediction
            time_mapping = {
                'morning': ['meditation', 'journal', 'yoga'],
                'afternoon': ['exercise', 'workout', 'run'],
                'evening': ['read', 'review', 'plan']
            }
            
            habit_lower = habit_name.lower()
            predicted = False
            
            for time, keywords in time_mapping.items():
                if any(kw in habit_lower for kw in keywords):
                    result['optimal_time'] = time
                    predicted = True
                    break
            
            # Fallback to user pattern if no keyword match
            if not predicted:
                analysis = self.analyze_habit_patterns(user_id)
                if analysis['status'] == 'success':
                    result['optimal_time'] = analysis['best_time_of_day']
            
            # Add AI confidence score if available
            if self.nlp:
                nlp_result = self.nlp(habit_name[:512])
                if nlp_result:
                    result['confidence'] = max(r['score'] for r in nlp_result)
                
        except Exception as e:
            result['status'] = 'error'
            result['error'] = str(e)
            logger.error(f"Time prediction failed for habit '{habit_name}': {str(e)}")
        
        return result
    
    def update_streaks(self) -> Dict[str, Any]:
        """
        Update streak counts for all users (typically run as a cron job)
        
        Returns:
            Dictionary containing operation results
        """
        result = {
            'status': 'success',
            'users_updated': 0,
            'error': None
        }
        
        try:
            connection = self.get_db_connection()
            if not connection:
                result['status'] = 'error'
                result['error'] = 'Database connection failed'
                return result
                
            with connection.cursor() as cursor:
                # Reset missed daily habits
                update_query = """
                UPDATE habits 
                SET streak = 0 
                WHERE frequency = 'daily' 
                AND last_completed < %s
                """
                yesterday = datetime.now() - timedelta(days=1)
                cursor.execute(update_query, (yesterday.date(),))
                result['users_updated'] = cursor.rowcount
                
                connection.commit()
                
        except Error as e:
            result['status'] = 'error'
            result['error'] = str(e)
            logger.error(f"Streak update failed: {str(e)}")
        finally:
            if connection and connection.is_connected():
                connection.close()
        
        return result

def validate_input(input_data: Dict[str, Any]) -> bool:
    """Validate input parameters"""
    required_fields = {
        'analyze': ['user_id'],
        'predict_time': ['habit_name', 'user_id']
    }
    
    action = input_data.get('action')
    if action not in ['analyze', 'predict_time', 'update_streaks']:
        return False
    
    if action in required_fields:
        return all(field in input_data for field in required_fields[action])
    
    return True

def main():
    """Main entry point for the script"""
    try:
        # Parse input
        if len(sys.argv) < 2:
            print(json.dumps({'status': 'error', 'error': 'No input file provided'}))
            sys.exit(1)
            
        # Read input from file
        input_file = sys.argv[1]
        try:
            with open(input_file, 'r') as f:
                input_data = json.load(f)
        except Exception as e:
            print(json.dumps({'status': 'error', 'error': f'Failed to read input file: {str(e)}'}))
            sys.exit(1)
        
        # Validate input
        if not validate_input(input_data):
            print(json.dumps({'status': 'error', 'error': 'Invalid or missing parameters'}))
            sys.exit(1)
        
        # Initialize configuration
        config = {
            'db_host': input_data.get('db_host', 'localhost'),
            'db_name': input_data.get('db_name', 'pacepilot'),
            'db_user': input_data.get('db_user', 'root'),
            'db_pass': input_data.get('db_pass', ''),
            'db_charset': input_data.get('db_charset', 'utf8mb4'),
            'hf_task_model': input_data.get('hf_task_model', 'distilbert-base-uncased')
        }
        
        # Initialize engine and process request
        engine = HabitEngine(config)
        action = input_data['action']
        
        if action == 'analyze':
            result = engine.analyze_habit_patterns(int(input_data['user_id']))
        elif action == 'predict_time':
            result = engine.predict_optimal_habit_time(
                input_data['habit_name'],
                int(input_data['user_id'])
            )
        else:  # update_streaks
            result = engine.update_streaks()
        
        print(json.dumps(result))
        
    except Exception as e:
        logger.error(f"Unexpected error: {str(e)}")
        print(json.dumps({'status': 'error', 'error': 'Internal server error'}))
        sys.exit(1)

if __name__ == "__main__":
    main()