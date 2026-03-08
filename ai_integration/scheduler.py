#!/usr/bin/env python3
"""
Advanced Task Scheduler with AI Integration

Features:
- Intelligent task scheduling based on priorities and energy levels
- Natural language task parsing
- Habit integration
- Energy profile analysis
"""

import json
import sys
import logging
from datetime import datetime, timedelta
from typing import Dict, List, Optional, Tuple, DefaultDict
from collections import defaultdict
import mysql.connector
from mysql.connector import Error
from transformers import pipeline, Pipeline
import numpy as np

# Configure logging
logging.basicConfig(
    level=logging.INFO,
    format='%(asctime)s - %(name)s - %(levelname)s - %(message)s'
)
logger = logging.getLogger(__name__)

class DatabaseManager:
    """Handles all database operations"""
    
    def __init__(self, config: Dict[str, str]):
        self.config = config
    
    def get_connection(self) -> Optional[mysql.connector.connection.MySQLConnection]:
        """Establish database connection"""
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
    
    def fetch_user_tasks(self, user_id: int) -> Optional[List[Dict]]:
        """Retrieve user's incomplete tasks"""
        connection = self.get_connection()
        if not connection:
            return None
            
        try:
            with connection.cursor(dictionary=True) as cursor:
                query = """
                SELECT id, title, description, duration, priority, due_date, completed
                FROM tasks 
                WHERE user_id = %s AND completed = FALSE
                ORDER BY 
                    CASE priority 
                        WHEN 'high' THEN 1 
                        WHEN 'medium' THEN 2 
                        WHEN 'low' THEN 3 
                    END,
                    due_date ASC
                """
                cursor.execute(query, (user_id,))
                return cursor.fetchall()
        except Error as e:
            logger.error(f"Failed to fetch tasks: {str(e)}")
            return None
        finally:
            if connection.is_connected():
                connection.close()
    
    def fetch_user_habits(self, user_id: int) -> Optional[List[Dict]]:
        """Retrieve user's habits"""
        connection = self.get_connection()
        if not connection:
            return None
            
        try:
            with connection.cursor(dictionary=True) as cursor:
                query = """
                SELECT id, name, frequency, streak, last_completed, preferred_time
                FROM habits 
                WHERE user_id = %s
                """
                cursor.execute(query, (user_id,))
                return cursor.fetchall()
        except Error as e:
            logger.error(f"Failed to fetch habits: {str(e)}")
            return None
        finally:
            if connection.is_connected():
                connection.close()

class TaskAnalyzer:
    """Handles NLP analysis of tasks"""
    
    def __init__(self, model_name: str = 'distilbert-base-uncased'):
        try:
            self.nlp = pipeline(
                "text-classification",
                model=model_name
            )
        except Exception as e:
            logger.error(f"Failed to initialize NLP model: {str(e)}")
            raise
    
    def analyze_priority(self, text: str) -> str:
        """Determine task priority using NLP"""
        try:
            result = self.nlp(text[:512])  # Limit input size
            if any(r['label'] == 'URGENT' and r['score'] > 0.7 for r in result):
                return 'high'
            elif any(r['label'] == 'IMPORTANT' and r['score'] > 0.7 for r in result):
                return 'medium'
            return 'low'
        except Exception as e:
            logger.warning(f"Priority analysis failed: {str(e)}")
            return 'medium'
    
    def extract_time_suggestion(self, text: str) -> str:
        """Extract time suggestion from natural language"""
        text_lower = text.lower()
        if 'morning' in text_lower:
            return 'morning'
        elif 'afternoon' in text_lower:
            return 'afternoon'
        elif 'evening' in text_lower:
            return 'evening'
        return 'afternoon'  # Default

class EnergyProfile:
    """Manages user's energy patterns"""
    
    def __init__(self):
        self.profile = {
            'morning': 0.8,  # Energy level (0-1)
            'afternoon': 0.6,
            'evening': 0.4
        }
    
    def analyze_from_tasks(self, tasks: List[Dict]) -> None:
        """Adjust energy profile based on task completion history"""
        if not tasks:
            return
            
        # Simplified analysis - in production would use historical data
        morning_completed = sum(1 for t in tasks if 
                              t.get('completed_at') and 
                              t['completed_at'].hour < 12)
        total_completed = sum(1 for t in tasks if t.get('completed_at'))
        
        if total_completed > 0:
            self.profile['morning'] = min(0.9, 0.5 + (morning_completed / total_completed) * 0.4)

class TaskScheduler:
    """Main scheduling engine"""
    
    def __init__(self, config: Dict[str, str]):
        self.db = DatabaseManager(config)
        self.analyzer = TaskAnalyzer(config.get('hf_task_model', 'distilbert-base-uncased'))
        self.energy_profile = EnergyProfile()
    
    def generate_schedule(self, user_id: int, days: int = 7) -> Dict:
        """
        Generate optimized weekly schedule
        Args:
            user_id: ID of the user
            days: Number of days to schedule (default 7)
        Returns:
            Dictionary containing the schedule
        """
        result = {
            'status': 'success',
            'schedule': defaultdict(list),
            'energy_profile': self.energy_profile.profile,
            'error': None
        }
        
        try:
            # Get user data
            tasks = self.db.fetch_user_tasks(user_id)
            habits = self.db.fetch_user_habits(user_id)
            
            if not tasks and not habits:
                result['status'] = 'no_tasks'
                return result
            
            # Update energy profile
            if tasks:
                self.energy_profile.analyze_from_tasks(tasks)
                result['energy_profile'] = self.energy_profile.profile
            
            # Schedule fixed habits first
            self._schedule_habits(habits, result['schedule'])
            
            # Schedule tasks based on priority and energy
            self._schedule_tasks(tasks, result['schedule'])
            
        except Exception as e:
            result['status'] = 'error'
            result['error'] = str(e)
            logger.error(f"Scheduling failed for user {user_id}: {str(e)}")
        
        return result
    
    def _schedule_habits(self, habits: List[Dict], schedule: DefaultDict) -> None:
        """Schedule fixed habits"""
        if not habits:
            return
            
        for habit in habits:
            preferred_time = habit.get('preferred_time') or self._determine_habit_time(habit['name'])
            duration = 15  # Default duration for habits
            
            if 'exercise' in habit['name'].lower():
                duration = 30
            
            schedule[preferred_time].append({
                'type': 'habit',
                'id': habit['id'],
                'name': habit['name'],
                'duration': duration
            })
    
    def _determine_habit_time(self, habit_name: str) -> str:
        """Determine best time for a habit"""
        habit_lower = habit_name.lower()
        if any(word in habit_lower for word in ['meditation', 'journal', 'yoga']):
            return '08:00'  # Morning
        elif any(word in habit_lower for word in ['exercise', 'workout']):
            return '18:00'  # Evening
        return '12:00'  # Noon default
    
    def _schedule_tasks(self, tasks: List[Dict], schedule: DefaultDict) -> None:
        """Schedule tasks based on priority and energy"""
        if not tasks:
            return
            
        available_slots = {
            'morning': self.energy_profile.profile['morning'] * 4,  # hours
            'afternoon': self.energy_profile.profile['afternoon'] * 4,
            'evening': self.energy_profile.profile['evening'] * 2
        }
        
        for task in tasks:
            duration_hours = task['duration'] / 60 if task.get('duration') else 1
            priority = task.get('priority') or self.analyzer.analyze_priority(task['title'])
            
            # Find best time slot based on priority and energy
            if priority == 'high':
                time_slot = 'morning'
            elif priority == 'medium':
                time_slot = 'afternoon'
            else:
                time_slot = 'evening'
            
            if available_slots[time_slot] >= duration_hours:
                schedule[f"{time_slot}_tasks"].append({
                    'id': task['id'],
                    'title': task['title'],
                    'duration': task.get('duration', 60),  # Default 60 minutes
                    'priority': priority
                })
                available_slots[time_slot] -= duration_hours
    
    def parse_natural_language_task(self, text: str) -> Dict:
        """
        Parse natural language task description
        Args:
            text: Natural language task description
        Returns:
            Dictionary with structured task data
        """
        result = {
            'status': 'success',
            'task': {
                'title': text,
                'duration': 30,  # Default duration in minutes
                'priority': 'medium',
                'time_suggestion': 'afternoon'
            },
            'error': None
        }
        
        try:
            # Extract duration if mentioned
            if 'minute' in text.lower():
                try:
                    duration = int(text.lower().split('minute')[0].split()[-1])
                    result['task']['duration'] = min(duration, 240)  # Cap at 4 hours
                except (ValueError, IndexError):
                    pass
            
            # Analyze priority
            result['task']['priority'] = self.analyzer.analyze_priority(text)
            
            # Suggest time
            result['task']['time_suggestion'] = self.analyzer.extract_time_suggestion(text)
            
        except Exception as e:
            result['status'] = 'error'
            result['error'] = str(e)
            logger.error(f"Failed to parse task: {str(e)}")
        
        return result

def validate_input(input_data: Dict) -> bool:
    """Validate input parameters"""
    required_fields = {
        'generate_schedule': ['user_id'],
        'parse_task': ['task_text']
    }
    
    action = input_data.get('action')
    if action not in required_fields:
        return False
    
    return all(field in input_data for field in required_fields[action])

def main():
    """Main entry point"""
    try:
        # Parse input
        if len(sys.argv) < 2:
            print(json.dumps({'status': 'error', 'error': 'No input provided'}))
            sys.exit(1)
            
        try:
            # Read input from file
            input_file = sys.argv[1]
            with open(input_file, 'r') as f:
                input_data = json.load(f)
        except Exception as e:
            print(json.dumps({
                'status': 'error', 
                'error': f'Failed to read input: {str(e)}',
                'argv': sys.argv
            }))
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
        
        # Initialize scheduler and process request
        scheduler = TaskScheduler(config)
        action = input_data['action']
        
        if action == 'generate_schedule':
            result = scheduler.generate_schedule(int(input_data['user_id']))
        elif action == 'parse_task':
            result = scheduler.parse_natural_language_task(input_data['task_text'])
        
        print(json.dumps(result))
        
    except Exception as e:
        logger.error(f"Unexpected error: {str(e)}")
        print(json.dumps({'status': 'error', 'error': 'Internal server error'}))
        sys.exit(1)

if __name__ == "__main__":
    main()